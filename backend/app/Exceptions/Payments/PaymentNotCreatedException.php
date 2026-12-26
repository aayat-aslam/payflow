<?php

namespace App\Exceptions\Payments;

/**
 * The provider definitely did not create a payment, so a new attempt is safe.
 * Timeouts and server errors must use PaymentGatewayException instead, because
 * the provider may have created the payment before the error.
 */
class PaymentNotCreatedException extends PaymentGatewayException {}
