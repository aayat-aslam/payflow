<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;
use Illuminate\Support\Facades\DB;

class CheckoutExpirationService
{
    public function __construct(
        private readonly PaymentSyncService $sync,
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentStateTransitionService $transitions
    ) {}

    /**
     * Expire an abandoned checkout, unless the provider says it was paid.
     *
     * A payment the provider can't cancel stays open, because the customer
     * could still pay it. Allowing another payment could charge them twice.
     */
    public function expire(Payment $payment): bool
    {
        // The customer may have paid and closed the page.
        $payment = $this->sync->sync($payment);

        // Also false if the customer has just reopened the checkout.
        if (! $payment->canExpireCheckout()) {
            return false;
        }

        if (! empty($payment->gateway_order_id)) {
            $result = $this->gateways->driver($payment->gateway)->cancel($payment);

            if ($result) {
                $this->transitions->apply($payment->gateway, ...$result);
            }
        }

        return DB::transaction(function () use ($payment) {
            $payment = Payment::query()
                ->lockForUpdate()
                ->findOrFail($payment->id);

            $cancelled = $payment->status === Payment::STATUS_CANCELLED;

            if (! $cancelled && ! $payment->canExpireCheckout()) {
                return false;
            }

            return $payment->update([
                'checkout_status' => Payment::CHECKOUT_EXPIRED,
                'abandoned_at' => now(),
            ]);
        });
    }
}
