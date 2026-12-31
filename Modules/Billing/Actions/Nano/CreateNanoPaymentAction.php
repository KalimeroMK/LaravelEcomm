<?php

declare(strict_types=1);

namespace Modules\Billing\Actions\Nano;

use Brick\Math\BigDecimal;
use Modules\Billing\Models\NanoPayment;
use Modules\Order\Models\Order;
use RuntimeException;

class CreateNanoPaymentAction
{
    /**
     * Adds up to 0.009999 XNO to the quote so that no two orders ever ask for the same amount.
     */
    public function execute(Order $order, BigDecimal $quote): NanoPayment
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $amountRaw = (string) $quote
                ->plus(BigDecimal::ofUnscaledValue(random_int(1, 9999), 6))
                ->withPointMovedRight(NanoPayment::RAW_DECIMALS)
                ->toBigInteger();

            // The unique index on amount_raw decides when two checkouts pick the same amount at once.
            $payment = NanoPayment::createOrFirst(['amount_raw' => $amountRaw], [
                'order_id' => $order->id,
                'account' => config('nano.account'),
                'expires_at' => now()->addMinutes((int) config('nano.quote_minutes')),
            ]);

            if ($payment->wasRecentlyCreated) {
                return $payment;
            }
        }

        throw new RuntimeException('Could not find a free Nano amount.');
    }
}
