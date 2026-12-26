<?php

namespace App\DTOs\Payments;

final readonly class GatewayRefundResult
{
    /**
     * @param  string  $status  A Refund::STATUS_* value.
     * @param  string|null  $gatewayPaymentId  The refunded payment at the provider.
     * @param  string|null  $reference  Our refund reference, if the refund was started here.
     */
    public function __construct(
        public string $status,
        public ?string $gatewayRefundId = null,
        public ?string $gatewayPaymentId = null,
        public ?string $reference = null,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $failureMessage = null,
    ) {}
}
