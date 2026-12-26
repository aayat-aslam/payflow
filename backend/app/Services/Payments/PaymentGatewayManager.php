<?php

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGatewayInterface;
use App\Exceptions\Payments\PaymentNotCreatedException;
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
            throw new PaymentNotCreatedException(
                "Unsupported payment gateway: {$gateway}"
            );
        }

        $instance = App::make($configuration['class']);

        if (! $instance instanceof PaymentGatewayInterface) {
            throw new PaymentNotCreatedException(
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
