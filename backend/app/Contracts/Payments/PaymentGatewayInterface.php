<?php

namespace App\Contracts\Payments;

use App\DTOs\Payments\GatewayPaymentResult;
use App\Models\Order;
use App\Models\Payment;

interface PaymentGatewayInterface
{
    /**
     * Create a payment session or payment intent
     * with the selected payment provider.
     *
     * The implementation must not mark an order as paid.
     * Only verified payment confirmation can do that.
     */
    public function createPayment(
        Payment $payment,
        Order $order
    ): GatewayPaymentResult;

    /**
     * Ask the provider how a payment ended.
     *
     * Returns the matching webhook event as [type, payload], or null while
     * the payment is unfinished.
     *
     * @return array{0: string, 1: array}|null
     */
    public function findResult(Payment $payment): ?array;

    /**
     * Cancel an unpaid payment at the provider, so it can no longer be paid.
     *
     * Returns the matching webhook event as [type, payload], or null when the
     * payment can't be cancelled and may still be paid.
     *
     * @return array{0: string, 1: array}|null
     */
    public function cancel(Payment $payment): ?array;
}
