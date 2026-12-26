<?php

namespace Tests\Unit\Payments;

use App\Exceptions\Payments\PaymentGatewayException;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Payments\Gateways\StripeGateway;
use App\Services\Payments\PaymentGatewayManager;
use Tests\TestCase;

class PaymentGatewayManagerTest extends TestCase
{
    public function test_it_resolves_stripe_gateway(): void
    {
        $gateway = app(PaymentGatewayManager::class)
            ->driver('stripe');

        $this->assertInstanceOf(
            StripeGateway::class,
            $gateway
        );
    }

    public function test_it_resolves_razorpay_gateway(): void
    {
        $gateway = app(PaymentGatewayManager::class)
            ->driver('razorpay');

        $this->assertInstanceOf(
            RazorpayGateway::class,
            $gateway
        );
    }

    public function test_it_throws_for_unsupported_gateway(): void
    {
        $this->expectException(PaymentGatewayException::class);

        app(PaymentGatewayManager::class)
            ->driver('unsupported');
    }

    public function test_it_resolves_the_default_gateway(): void
    {
        config([
            'payments.default' => 'razorpay',
        ]);

        $gateway = app(PaymentGatewayManager::class)->default();

        $this->assertInstanceOf(
            RazorpayGateway::class,
            $gateway
        );
    }
}
