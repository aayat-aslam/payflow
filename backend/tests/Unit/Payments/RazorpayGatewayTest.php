<?php

namespace Tests\Unit\Payments;

use App\Exceptions\Payments\PaymentGatewayException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\Gateways\RazorpayGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayGatewayTest extends TestCase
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

    public function test_it_creates_a_razorpay_order(): void
    {
        config([
            'payments.gateways.razorpay.key_id' => 'rzp_test_key',
            'payments.gateways.razorpay.key_secret' => 'rzp_test_secret',
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
        ]);

        Http::fake([
            'api.razorpay.com/*' => Http::response([
                'id' => 'order_test_123',
                'entity' => 'order',
                'amount' => 49900,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);

        $result = app(RazorpayGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );

        $this->assertSame('razorpay', $result->gateway);

        $this->assertSame(
            'order_test_123',
            $result->gatewayOrderId
        );

        $this->assertSame(
            'rzp_test_key',
            $result->publicKey
        );

        $this->assertSame('pending', $result->status);

        Http::assertSent(function (Request $request) {
            $data = $request->data();

            return str_contains(
                $request->url(),
                '/orders'
            )
                && ($data['amount'] ?? null) === 49900
                && ($data['currency'] ?? null) === 'INR'
                && $request['notes'] === [
                    'order_id' => '20',
                    'payment_id' => '10',
                    'payment_reference' => 'PF-PAYMENT-001',
                ];
        });
    }

    public function test_it_throws_when_razorpay_credentials_are_missing(): void
    {
        config([
            'payments.gateways.razorpay.key_id' => null,
            'payments.gateways.razorpay.key_secret' => null,
        ]);

        $this->expectException(PaymentGatewayException::class);

        app(RazorpayGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );
    }

    public function test_it_handles_razorpay_api_failure(): void
    {
        config([
            'payments.gateways.razorpay.key_id' => 'rzp_test_key',
            'payments.gateways.razorpay.key_secret' => 'rzp_test_secret',
        ]);

        Http::fake([
            'api.razorpay.com/*' => Http::response([
                'error' => [
                    'description' => 'Invalid order request',
                ],
            ], 400),
        ]);

        $this->expectException(PaymentGatewayException::class);
        // The provider's own error text must not reach customers.
        $this->expectExceptionMessageMatches('/^Razorpay could not create the payment\.$/');

        app(RazorpayGateway::class)->createPayment(
            $this->makePayment(),
            $this->makeOrder()
        );
    }
}
