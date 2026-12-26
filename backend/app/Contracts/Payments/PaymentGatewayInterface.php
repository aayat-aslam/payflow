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
}
