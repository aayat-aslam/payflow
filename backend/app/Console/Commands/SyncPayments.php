<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;
use Illuminate\Console\Command;
use Throwable;

class SyncPayments extends Command
{
    protected $signature = 'payments:sync
        {--order= : Only check payments for this order ID}';

    protected $description = 'Update unfinished payments whose webhook never arrived';

    public function handle(
        PaymentGatewayManager $gateways,
        PaymentStateTransitionService $transitions
    ): int {

        $order = $this->option('order');

        if ($order !== null && ! ctype_digit($order)) {
            $this->error('The --order option must be an order ID.');

            return self::INVALID;
        }

        $payments = Payment::query()
            ->whereIn('status', [
                Payment::STATUS_INITIATED,
                Payment::STATUS_PENDING,
            ])
            ->when($order !== null, fn ($query) => $query->where('order_id', $order))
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
                $result = $gateways->driver($payment->gateway)->findResult($payment);

                if ($result) {
                    // Same checks as a webhook, including amount and currency.
                    $transitions->apply($payment->gateway, ...$result);
                }

                $this->line("{$label}: {$payment->fresh()->status}");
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
