<?php

namespace App\Services\Payments\Gateways;

use App\Contracts\Payments\PaymentGatewayInterface;
use App\DTOs\Payments\GatewayPaymentResult;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Exceptions\Payments\PaymentNotCreatedException;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RazorpayGateway implements PaymentGatewayInterface
{
    public function createPayment(
        Payment $payment,
        Order $order
    ): GatewayPaymentResult {

        $keyId = config('payments.gateways.razorpay.key_id');

        $keySecret = config('payments.gateways.razorpay.key_secret');

        if (empty($keyId) || empty($keySecret)) {
            throw new PaymentNotCreatedException(
                'Razorpay credentials are not configured.'
            );
        }

        $baseUrl = rtrim(
            config('payments.gateways.razorpay.api_url'),
            '/'
        );

        try {
            $response = Http::withBasicAuth($keyId, $keySecret)
                ->acceptJson()
                ->timeout(config('payments.http.timeout', 15))
                ->connectTimeout(
                    config('payments.http.connect_timeout', 5)
                )
                ->post($baseUrl.'/orders', [
                    'amount' => $payment->amount,

                    'currency' => strtoupper($payment->currency),

                    'receipt' => substr(
                        $payment->payment_reference,
                        0,
                        40
                    ),

                    'notes' => [
                        'order_id' => (string) $order->id,

                        'payment_id' => (string) $payment->id,

                        'payment_reference' => $payment->payment_reference,
                    ],
                ]);

            $response->throw();

            $data = $response->json();

            if (empty($data['id'])) {
                throw new PaymentGatewayException(
                    'Razorpay returned an invalid order response.'
                );
            }

            return new GatewayPaymentResult(
                gateway: 'razorpay',
                gatewayOrderId: $data['id'],
                gatewayPaymentId: null,
                status: Payment::STATUS_PENDING,
                publicKey: $keyId,
                rawResponse: $data,
            );

        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException(
                'Unable to connect to Razorpay. Reconcile the payment before retrying.',
                previous: $exception
            );

        } catch (RequestException $exception) {
            Log::error('Razorpay order creation failed.', [
                'payment_reference' => $payment->payment_reference,
                'status' => $exception->response->status(),
                'error' => $exception->response->json('error'),
            ]);

            $message = 'Razorpay could not create the payment.';

            // These errors mean the request was refused. For any other error
            // the payment may exist, so it has to be checked first.
            if ($exception->response->clientError() && ! in_array($exception->response->status(), [408, 409], true)) {
                throw new PaymentNotCreatedException($message, previous: $exception);
            }

            throw new PaymentGatewayException($message, previous: $exception);
        }
    }

    public function findResult(Payment $payment): ?array
    {
        $payments = Http::withBasicAuth(
            (string) config('payments.gateways.razorpay.key_id'),
            (string) config('payments.gateways.razorpay.key_secret')
        )
            ->acceptJson()
            ->timeout(config('payments.http.timeout', 15))
            ->connectTimeout(config('payments.http.connect_timeout', 5))
            ->get(
                rtrim(config('payments.gateways.razorpay.api_url'), '/').
                '/orders/'.$payment->gateway_order_id.'/payments'
            )
            ->throw()
            ->json('items', []);

        // One order can have several declined attempts before a captured one.
        $captured = collect($payments)->firstWhere('status', 'captured');

        return $captured
            ? ['payment.captured', ['payload' => ['payment' => ['entity' => $captured]]]]
            : null;
    }

    public function cancel(Payment $payment): ?array
    {
        // Razorpay has no way to cancel an order.
        return null;
    }
}
