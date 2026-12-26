<?php

namespace App\DTOs\Payments;

final readonly class GatewayPaymentResult
{
    public function __construct(
        public string $gateway,
        public ?string $gatewayOrderId,
        public ?string $gatewayPaymentId,
        public string $status,
        public ?string $clientSecret = null,
        public ?string $checkoutUrl = null,
        public ?string $publicKey = null,
        public array $rawResponse = [],
    ) {}

    public function toArray(): array
    {
        return [
            'gateway' => $this->gateway,
            'gateway_order_id' => $this->gatewayOrderId,
            'gateway_payment_id' => $this->gatewayPaymentId,
            'status' => $this->status,
            'client_secret' => $this->clientSecret,
            'checkout_url' => $this->checkoutUrl,
            'public_key' => $this->publicKey,
            'raw_response' => $this->rawResponse,
        ];
    }
}
