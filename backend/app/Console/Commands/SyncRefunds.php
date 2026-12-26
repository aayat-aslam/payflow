<?php

namespace App\Console\Commands;

use App\Models\Refund;
use App\Services\Payments\RefundService;
use Illuminate\Console\Command;
use Throwable;

class SyncRefunds extends Command
{
    protected $signature = 'refunds:sync';

    protected $description = 'Update pending refunds with the result from the payment provider';

    public function handle(RefundService $refunds): int
    {
        $failed = 0;

        foreach (Refund::query()->where('status', Refund::STATUS_PENDING)->with('payment')->lazyById() as $refund) {
            try {
                $this->line("Refund {$refund->id}: {$refunds->sync($refund)->status}");
            } catch (Throwable $exception) {
                // One failed check must not stop the others.
                report($exception);

                $failed++;

                $this->error("Refund {$refund->id}: could not be checked. {$exception->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
