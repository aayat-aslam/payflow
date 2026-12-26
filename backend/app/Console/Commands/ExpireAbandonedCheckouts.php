<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payments\CheckoutExpirationService;
use Illuminate\Console\Command;
use Throwable;

class ExpireAbandonedCheckouts extends Command
{
    protected $signature = 'payments:expire-checkouts';

    protected $description = 'Expire abandoned checkouts after checking they were not paid';

    public function handle(CheckoutExpirationService $expirationService): int
    {
        $expired = 0;
        $failed = 0;

        $payments = Payment::query()
            ->where('checkout_status', Payment::CHECKOUT_ACTIVE)
            ->where('checkout_expires_at', '<=', now())
            ->whereIn('status', [
                Payment::STATUS_INITIATED,
                Payment::STATUS_PENDING,
            ])
            ->lazyById();

        foreach ($payments as $payment) {
            try {
                if ($expirationService->expire($payment)) {
                    $expired++;
                }
            } catch (Throwable $exception) {
                // Left unchanged, so the next run tries again.
                report($exception);

                $failed++;

                $this->error("Payment {$payment->id}: could not be checked. {$exception->getMessage()}");
            }
        }

        $this->info("Expired {$expired} checkout(s).");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
