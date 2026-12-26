<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGatewayInterface;
use App\Exceptions\Payments\PaymentGatewayException;
use Illuminate\Support\Facades\App;

class PaymentGatewayManager
{
    public function driver(
        ?string $gateway = null
    ): PaymentGatewayInterface {

        $gateway = $gateway ?: config('payments.default');

        $configuration = config(
            "payments.gateways.{$gateway}"
        );

        if (empty($configuration['class'])) {
            throw new PaymentGatewayException(
                "Unsupported payment gateway: {$gateway}"
            );
        }

        $instance = App::make($configuration['class']);

        if (! $instance instanceof PaymentGatewayInterface) {
            throw new PaymentGatewayException(
                "Gateway {$gateway} must implement PaymentGatewayInterface."
            );
        }

        return $instance;
    }

    public function default(): PaymentGatewayInterface
    {
        return $this->driver();
    }
}
