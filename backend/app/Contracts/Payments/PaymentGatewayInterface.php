<?php

namespace App\Contracts\Payments;

use App\DTOs\Payments\GatewayPaymentResult;
use App\DTOs\Payments\GatewayRefundResult;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;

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

    /**
     * Send money back to the customer.
     *
     * A refund the provider refused is returned as failed. When it is unknown
     * whether the provider created the refund, a PaymentGatewayException is
     * thrown and the refund must be checked with findRefund().
     */
    public function refund(Refund $refund): GatewayRefundResult;

    /**
     * Look up a refund at the provider. Returns null when it doesn't exist.
     */
    public function findRefund(Refund $refund): ?GatewayRefundResult;

    /**
     * Read the refund from a verified refund webhook.
     *
     * Returns null when the event has no refund of a captured payment.
     */
    public function parseRefundEvent(array $payload): ?GatewayRefundResult;
}
