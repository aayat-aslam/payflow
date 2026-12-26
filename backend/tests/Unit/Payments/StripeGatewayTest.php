<?php

namespace Tests\Unit\Payments;

use App\Exceptions\Payments\PaymentGatewayException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\Gateways\StripeGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeGatewayTest extends TestCase
{
    private function makePayment(): Payment
    {
        return (new Payment)->forceFill([
            'id' => 10,
            'payment_reference' => 'PF-PAYMENT-001',
            'amount' => 49900,
            'currency' => 'INR',
        ]);
    }

    private function makeOrder(): Order
    {
        return (new Order)->forceFill([
            'id' => 20,
            'order_number' => 'PF-ORDER-001',
        ]);
    }

    public function test_it_creates_a_stripe_payment_intent(): void
    {
        config([
            'payments.gateways.stripe.secret_key' => 'sk_test_example',
            'payments.gateways.stripe.publishable_key' => 'pk_test_example',
            'payments.gateways.stripe.api_url' => 'https://api.stripe.com/v1',
        ]);

        Http::fake([
            'api.stripe.com/*' => Http::response([
                'id' => 'pi_test_123',
                'client_secret' => 'pi_test_secret',
                'status' => 'requires_payment_method',
                'amount' => 49900,
                'currency' => 'inr',
            ], 200),
        ]);

        $result = app(StripeGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );

        $this->assertSame('stripe', $result->gateway);

        $this->assertSame(
            'pi_test_123',
            $result->gatewayOrderId
        );

        $this->assertSame(
            'pi_test_secret',
            $result->clientSecret
        );

        $this->assertSame('pending', $result->status);

        $this->assertArrayNotHasKey('client_secret', $result->rawResponse);

        Http::assertSent(function (Request $request) {
            return str_contains(
                $request->url(),
                '/payment_intents'
            )
                && $request->hasHeader(
                    'Idempotency-Key',
                    'PF-PAYMENT-001'
                )
                && $request['amount'] === '49900'
                && $request['currency'] === 'inr'
                && $request['metadata'] === [
                    'order_id' => '20',
                    'payment_id' => '10',
                    'payment_reference' => 'PF-PAYMENT-001',
                ];
        });
    }

    public function test_it_throws_when_stripe_credentials_are_missing(): void
    {
        config([
            'payments.gateways.stripe.secret_key' => null,
        ]);

        $this->expectException(PaymentGatewayException::class);

        app(StripeGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );
    }

    public function test_it_handles_stripe_api_failure(): void
    {
        config([
            'payments.gateways.stripe.secret_key' => 'sk_test_example',
        ]);

        Http::fake([
            'api.stripe.com/*' => Http::response([
                'error' => [
                    'message' => 'Invalid request',
                ],
            ], 400),
        ]);

        $this->expectException(PaymentGatewayException::class);
        // The provider's own error text must not reach customers.
        $this->expectExceptionMessageMatches('/^Stripe could not create the payment\.$/');

        app(StripeGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );
    }
}
