<?php

declare(strict_types=1);

namespace Modules\Cart\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Modules\Cart\Mail\AbandonedCartSecondEmail;
use Modules\Cart\Models\AbandonedCart;

class SendAbandonedCartSecondEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public AbandonedCart $abandonedCart;

    /**
     * Maximum attempts for the job.
     */
    public int $tries = 3;

    /**
     * Time before retrying a failed job (in seconds).
     */
    public int $backoff = 30;

    /**
     * The cart may be cleaned up or recovered before the job runs.
     */
    public bool $deleteWhenMissingModels = true;

    public function __construct(AbandonedCart $abandonedCart)
    {
        $this->abandonedCart = $abandonedCart;
    }

    public function handle(): void
    {
        // Check if email should still be sent
        if (! $this->abandonedCart->shouldSendSecondEmail()) {
            return;
        }

        $email = $this->abandonedCart->email ?? $this->abandonedCart->user?->email;

        if (! $email) {
            return;
        }

        Mail::to($email)->send(new AbandonedCartSecondEmail($this->abandonedCart));

        // Mark second email as sent
        $this->abandonedCart->update(['second_email_sent' => now()]);
    }
}
