<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payments\PaymentSyncService;
use Illuminate\Console\Command;
use Throwable;

class SyncPayments extends Command
{
    protected $signature = 'payments:sync
        {--order= : Only check payments for this order ID}
        {--hours= : Only check payments started in the last given hours}';

    protected $description = 'Update unfinished payments whose webhook never arrived';

    public function handle(PaymentSyncService $sync): int
    {
        $order = $this->option('order');
        $hours = $this->option('hours');

        foreach (['order' => $order, 'hours' => $hours] as $name => $value) {
            if ($value !== null && ! ctype_digit((string) $value)) {
                $this->error("The --{$name} option must be a number.");

                return self::INVALID;
            }
        }

        $payments = Payment::query()
            ->whereIn('status', [
                Payment::STATUS_INITIATED,
                Payment::STATUS_PENDING,
            ])
            ->when($order !== null, fn ($query) => $query->where('order_id', $order))
            ->when($hours !== null, fn ($query) => $query->where('created_at', '>=', now()->subHours((int) $hours)))
            ->lazyById();

        $checked = 0;
        $failed = 0;

        foreach ($payments as $payment) {
            $checked++;

            $label = "Order {$payment->order_id}, payment {$payment->id}";

            if (empty($payment->gateway_order_id)) {
                $this->warn("{$label}: no provider ID saved, check it in the {$payment->gateway} dashboard.");

                continue;
            }

            try {
                $this->line("{$label}: {$sync->sync($payment)->status}");
            } catch (Throwable $exception) {
                // One failed check must not stop the others.
                report($exception);

                $failed++;

                $this->error("{$label}: could not be checked. {$exception->getMessage()}");
            }
        }

        if ($checked === 0) {
            $this->info('No unfinished payments found.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
