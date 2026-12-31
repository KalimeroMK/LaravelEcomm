<?php

declare(strict_types=1);

namespace Modules\Front\Actions;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\Nano\CreateNanoPaymentAction;
use Modules\Billing\Actions\Nano\QuoteNanoPaymentAction;
use Modules\Billing\Models\NanoPayment;
use Modules\Core\Helpers\Helper;
use Modules\Coupon\Actions\ApplyCouponAction;
use Modules\Order\Actions\StoreOrderAction;
use Modules\Order\DTOs\OrderDTO;
use Modules\Order\Http\Requests\Store as OrderStoreRequest;
use Modules\Order\Models\Order;
use Throwable;

class ProcessCheckoutAction
{
    public function __construct(
        private readonly StoreOrderAction $storeOrderAction,
        private readonly ApplyCouponAction $applyCouponAction,
        private readonly QuoteNanoPaymentAction $quoteNanoPaymentAction,
        private readonly CreateNanoPaymentAction $createNanoPaymentAction,
    ) {}

    public function execute(OrderStoreRequest $request): RedirectResponse
    {
        $user = Auth::user();
        $userId = (string) ($user?->id ?? '');
        $cartItems = Helper::getAllProductFromCart($userId);
        $subtotal = Helper::totalCartPrice($userId);
        $quantity = $cartItems->sum('quantity');

        if ($cartItems->isEmpty()) {
            return redirect()->back()->with('error', 'Your cart is empty.');
        }

        // Reject lines that exceed the available stock before taking payment.
        foreach ($cartItems as $line) {
            $product = $line->product;
            if ($product && ! $product->isDownloadable() && ! $product->isVirtual()
                && $line->quantity > $product->stock) {
                return redirect()->back()->with(
                    'error',
                    __('Only :stock of ":title" left in stock.', [
                        'stock' => $product->stock,
                        'title' => $product->title,
                    ])
                );
            }
        }

        // Shipping
        $shippingId = null;
        $shippingCost = 0;

        if (Helper::cartRequiresShipping($userId)) {
            $shippingId = $request->input('shipping');
            $shipping = $shippingId ? Helper::shipping()->firstWhere('id', (int) $shippingId) : null;

            if (! $shipping && Helper::shipping()->isNotEmpty()) {
                return redirect()->back()->withInput()->with('error', __('Please choose a shipping method.'));
            }

            $shippingId = $shipping?->id;
            $shippingCost = $shipping?->price ?? 0;
        }

        // Coupon
        $couponData = session('coupon');
        $couponDiscount = $couponData['discount'] ?? 0;
        $couponId = $couponData['id'] ?? null;

        if (($couponData['free_shipping'] ?? false) && $couponDiscount === 0) {
            $couponDiscount = $shippingCost;
        }

        $totalAmount = max(0, $subtotal + $shippingCost - $couponDiscount);
        $paymentMethod = $request->input('payment_method', 'cod');

        $orderData = [
            'user_id' => $user?->id,
            'sub_total' => $subtotal,
            'shipping_id' => $shippingId,
            'total_amount' => $totalAmount,
            'quantity' => $quantity,
            'payment_method' => $paymentMethod,
            'payment_status' => 'pending',
            'status' => 'pending',
            'first_name' => $request->input('first_name'),
            'last_name' => $request->input('last_name'),
            'email' => $request->input('email'),
            'phone' => $request->input('phone'),
            'country' => $request->input('country'),
            'city' => $request->input('city'),
            'address1' => $request->input('address1'),
            'address2' => $request->input('address2'),
            'post_code' => $request->input('post_code'),
        ];

        // Payment gateway redirects — store order data in session and redirect
        if ($paymentMethod === 'paypal') {
            session()->put('pending_order', $orderData);

            return redirect()->route('payment');
        }

        if ($paymentMethod === 'stripe') {
            session()->put('pending_order', $orderData);

            return redirect()->route('stripe', Auth::id());
        }

        // Nano: price the order first, so a node or price outage leaves the cart as it was.
        $nanoQuote = null;

        if ($paymentMethod === 'nano') {
            try {
                $nanoQuote = $this->quoteNanoPaymentAction->execute((float) $totalAmount);
            } catch (Throwable $e) {
                report($e);

                return redirect()->back()->with('error', __('Nano payments are not available right now. Please choose another payment method.'));
            }
        }

        // COD and Nano: create the order immediately. A Nano order waits for its payment.
        /** @var array{0: Order, 1: NanoPayment|null} $created */
        $created = DB::transaction(function () use ($orderData, $nanoQuote): array {
            $order = $this->storeOrderAction->execute(OrderDTO::fromArray($orderData));

            return [$order, $nanoQuote ? $this->createNanoPaymentAction->execute($order, $nanoQuote) : null];
        });
        [$order, $nanoPayment] = $created;

        // One bulk update instead of a model-event-firing update per line,
        // then a single abandoned-cart conversion for the whole cart.
        \Modules\Cart\Models\Cart::whereIn('id', $cartItems->pluck('id'))
            ->update(['order_id' => $order->id]);

        app(\Modules\Cart\Services\AbandonedCartService::class)->markAsConverted(
            $user,
            $cartItems->first()?->session_id
        );

        if ($user && $request->has('save_address')) {
            $user->addresses()->create([
                'type' => 'shipping',
                'is_default' => $request->has('make_default_address'),
                'first_name' => $request->input('first_name'),
                'last_name' => $request->input('last_name'),
                'email' => $request->input('email'),
                'phone' => $request->input('phone'),
                'country' => $request->input('country'),
                'city' => $request->input('city'),
                'address1' => $request->input('address1'),
                'address2' => $request->input('address2'),
                'post_code' => $request->input('post_code'),
            ]);
        }

        if ($couponId) {
            $this->applyCouponAction->recordUsage(
                $couponId,
                $order->id,
                $user?->id,
                session()->getId(),
                $couponDiscount
            );
        }

        $order->decrementStock();

        if ($nanoPayment) {
            session()->forget(['cart', 'coupon', 'pending_order']);

            // The confirmation is sent once the payment is found.
            return redirect()->route('nano.show', $nanoPayment);
        }

        // Order confirmation to the customer (queued).
        $order->load('carts.product', 'user');
        $order->notifyCustomer(new \Modules\Order\Notifications\OrderPlacedNotification($order));

        session()->forget(['cart', 'coupon', 'pending_order']);

        return redirect()->route('front.index')->with(
            'success',
            'Order placed successfully! Order number: '.$order->order_number
        );
    }
}
