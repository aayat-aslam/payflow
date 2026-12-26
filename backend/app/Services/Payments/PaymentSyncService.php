<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;

class PaymentSyncService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly PaymentStateTransitionService $transitions
    ) {}

    /**
     * Update an unfinished payment with the provider's result.
     */
    public function sync(Payment $payment): Payment
    {
        if (! $payment->isActive() || empty($payment->gateway_order_id)) {
            return $payment;
        }

        $result = $this->gateways->driver($payment->gateway)->findResult($payment);

        if ($result) {
            // Same checks as a webhook, including amount and currency.
            $this->transitions->apply($payment->gateway, ...$result);
        }

        $payment->refresh()->update(['gateway_checked_at' => now()]);

        return $payment;
    }
}
