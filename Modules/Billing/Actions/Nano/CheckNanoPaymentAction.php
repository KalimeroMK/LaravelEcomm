<?php

declare(strict_types=1);

namespace Modules\Billing\Actions\Nano;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Billing\Models\NanoPayment;
use Modules\Billing\Services\NanoNode;
use Modules\Order\Models\Order;
use Modules\Order\Notifications\OrderPlacedNotification;

readonly class CheckNanoPaymentAction
{
    public function __construct(private NanoNode $node) {}

    /**
     * Marks the order paid when its payment is on the network, or cancels it once the quote is over.
     * A node failure throws before anything changes, so an outage never cancels an order.
     */
    public function execute(NanoPayment $payment): void
    {
        if ($payment->block_hash !== null) {
            return;
        }

        $graceEnd = $payment->expires_at->copy()->addMinutes((int) config('nano.grace_minutes'));
        $isOver = $graceEnd->isPast();
        $hash = $this->node->findPayment($payment->account, $payment->amount_raw, $payment->created_at);

        if ($hash !== null) {
            $this->markPaid($payment, $hash);
        } elseif ($isOver) {
            $this->cancel($payment);
        }
    }

    private function markPaid(NanoPayment $payment, string $hash): void
    {
        $order = DB::transaction(function () use ($payment, $hash): ?Order {
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $payment->refresh();

            if ($payment->block_hash !== null) {
                return null;
            }

            $payment->update(['block_hash' => $hash, 'paid_at' => now()]);
            $order->update(['payment_status' => 'paid', 'transaction_reference' => $hash]);

            return $order;
        });

        if ($order === null) {
            return;
        }

        if ($order->status === 'cancelled') {
            // The stock is already back on sale, so the shop decides: reopen the order or send the money back.
            Log::warning('Nano payment arrived for a cancelled order', ['order' => $order->order_number, 'block' => $hash]);

            return;
        }

        $order->load('carts.product', 'user');
        $order->notifyCustomer(new OrderPlacedNotification($order));
    }

    private function cancel(NanoPayment $payment): void
    {
        DB::transaction(function () use ($payment): void {
            $order = Order::whereKey($payment->order_id)->lockForUpdate()->firstOrFail();

            // Leave orders alone that were paid meanwhile or that the shop already handled.
            if ($order->status !== 'pending' || $order->payment_status !== 'pending') {
                return;
            }

            $order->update(['status' => 'cancelled']);
            $order->restoreStock();
        });
    }
}
