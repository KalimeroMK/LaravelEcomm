<?php

declare(strict_types=1);

namespace Modules\Billing\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Modules\Billing\Actions\Nano\CheckNanoPaymentAction;
use Modules\Billing\Models\NanoPayment;
use Throwable;

class CheckNanoPaymentsCommand extends Command
{
    protected $signature = 'nano:check-payments {--late : Look for payments of orders that are already cancelled}';

    protected $description = 'Confirm Nano payments and cancel orders that were not paid in time';

    public function handle(CheckNanoPaymentAction $check): int
    {
        $late = (bool) $this->option('late');
        $failed = false;

        NanoPayment::query()
            ->whereNull('block_hash')
            ->when($late, fn (Builder $query) => $query->where('expires_at', '>', now()->subDays((int) config('nano.late_days'))))
            ->whereHas('order', fn (Builder $query) => $query
                ->where('payment_status', 'pending')
                ->where('status', $late ? '=' : '!=', 'cancelled'))
            ->eachById(function (NanoPayment $payment) use ($check, &$failed): void {
                try {
                    $check->execute($payment);
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;
                }
            });

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
