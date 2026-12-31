<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Actions\Stripe\CreateStripeChargeAction;
use Modules\Billing\DTOs\StripeDTO;
use Modules\Billing\Http\Requests\Api\Stripe as StripeData;
use Modules\Core\Http\Controllers\Api\CoreController;
use Modules\Order\Models\Order;

class StripeController extends CoreController
{
    private CreateStripeChargeAction $createAction;

    public function __construct(CreateStripeChargeAction $createAction)
    {
        $this->middleware('auth:sanctum');
        $this->createAction = $createAction;
    }

    /**
     * success response method.
     */
    public function stripe(StripeData $request): JsonResponse
    {
        try {
            $transactionId = DB::transaction(function () use ($request): string {
                // The lock keeps two requests from charging the same order twice.
                $order = Order::query()
                    ->where('user_id', $request->user()->id)
                    ->lockForUpdate()
                    ->findOrFail($request->integer('order_id'));

                // Nano and PayPal orders wait for their own payment.
                if ($order->payment_status !== 'pending'
                    || ! in_array($order->status, ['pending', 'processing'], true)
                    || ! in_array($order->payment_method, ['cod', 'stripe'], true)) {
                    throw new \RuntimeException('This order cannot be paid by card');
                }

                $charge = $this->createAction->execute(new StripeDTO(
                    amount: (float) $order->total_amount,
                    currency: 'usd',
                    source: $request->string('stripeToken')->toString(),
                    description: 'Order '.$order->order_number,
                ));

                // Refunds need the charge id.
                $order->update([
                    'payment_method' => 'stripe',
                    'payment_status' => 'paid',
                    'status' => 'processing',
                    'transaction_reference' => $charge->id,
                ]);

                return $charge->id;
            });

            return $this
                ->setMessage('Payment successful')
                ->respond(['transaction_id' => $transactionId]);

        } catch (\Exception $e) {
            return $this
                ->setMessage('Payment failed: '.$e->getMessage())
                ->setStatusCode(400)
                ->respond(null);
        }
    }
}
