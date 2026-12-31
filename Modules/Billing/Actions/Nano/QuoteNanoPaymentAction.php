<?php

declare(strict_types=1);

namespace Modules\Billing\Actions\Nano;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Billing\Models\NanoPayment;
use Modules\Billing\Services\NanoNode;
use RuntimeException;

readonly class QuoteNanoPaymentAction
{
    public function __construct(private NanoNode $node) {}

    /**
     * Converts an order total to XNO, rounded up to 6 decimals. Throws instead of using a stale or made-up price.
     */
    public function execute(float $total): BigDecimal
    {
        if (! NanoPayment::isConfigured()) {
            throw new RuntimeException('Nano payments are not configured.');
        }

        if ($total <= 0) {
            throw new RuntimeException('There is nothing to pay with Nano.');
        }

        $this->node->assertAccount((string) config('nano.account'));

        return BigDecimal::of(number_format($total, 2, '.', ''))
            ->dividedBy($this->price(), 6, RoundingMode::Up);
    }

    private function price(): string
    {
        $currency = mb_strtolower((string) config('nano.currency'));

        return Cache::remember("nano_price_{$currency}", 60, function () use ($currency): string {
            $price = Http::timeout(10)->acceptJson()->get((string) config('nano.price_url'), [
                'ids' => 'nano',
                'vs_currencies' => $currency,
            ])->throw()->json("nano.{$currency}");

            if (! is_numeric($price) || $price <= 0) {
                throw new RuntimeException("No Nano price in {$currency}.");
            }

            return (string) $price;
        });
    }
}
