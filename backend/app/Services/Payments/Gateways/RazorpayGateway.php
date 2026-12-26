<?php

namespace App\Services\Payments\Gateways;

use App\Contracts\Payments\PaymentGatewayInterface;
use App\DTOs\Payments\GatewayPaymentResult;
use App\DTOs\Payments\GatewayRefundResult;
use App\Exceptions\Payments\PaymentGatewayException;
use App\Exceptions\Payments\PaymentNotCreatedException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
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

    public function refund(Refund $refund): GatewayRefundResult
    {
        $payment = $refund->payment;

        try {
            $response = $this->client()
                // Sending the same refund twice pays it out once.
                ->withHeaders(['X-Refund-Idempotency' => $refund->refund_reference])
                ->post("/payments/{$payment->gateway_payment_id}/refund", [
                    'amount' => $refund->amount,
                    'speed' => 'normal',
                    'notes' => ['refund_reference' => $refund->refund_reference],
                ]);
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException('Unable to connect to Razorpay.', previous: $exception);
        }

        // Refused, so no money moved. For any other error the refund may exist.
        if ($response->clientError() && ! in_array($response->status(), [408, 409], true)) {
            Log::error('Razorpay refund was refused.', [
                'refund_reference' => $refund->refund_reference,
                'status' => $response->status(),
                'error' => $response->json('error'),
            ]);

            return new GatewayRefundResult(
                status: Refund::STATUS_FAILED,
                failureMessage: $response->json('error.description')
                    ?? 'Razorpay refused the refund.',
            );
        }

        if (! $response->successful() || empty($response->json('id'))) {
            throw new PaymentGatewayException('Razorpay did not confirm the refund.');
        }

        return $this->toRefundResult($response->json());
    }

    public function findRefund(Refund $refund): ?GatewayRefundResult
    {
        $refunds = $this->client()
            ->get("/payments/{$refund->payment->gateway_payment_id}/refunds", ['count' => 100])
            ->throw()
            ->json('items', []);

        $match = collect($refunds)->first(fn (array $item) => $refund->gateway_refund_id
            ? $item['id'] === $refund->gateway_refund_id
            : ($item['notes']['refund_reference'] ?? null) === $refund->refund_reference);

        return $match ? $this->toRefundResult($match) : null;
    }

    public function parseRefundEvent(array $payload): ?GatewayRefundResult
    {
        $refund = $payload['payload']['refund']['entity'] ?? null;

        // Razorpay returns uncaptured payments by itself. Those were never paid.
        if (empty($refund['id']) || ($payload['payload']['payment']['entity']['captured'] ?? null) === false) {
            return null;
        }

        return $this->toRefundResult($refund);
    }

    private function toRefundResult(array $refund): GatewayRefundResult
    {
        return new GatewayRefundResult(
            status: match ($refund['status'] ?? null) {
                'processed' => Refund::STATUS_SUCCEEDED,
                'failed' => Refund::STATUS_FAILED,
                default => Refund::STATUS_PENDING,
            },
            gatewayRefundId: $refund['id'],
            gatewayPaymentId: $refund['payment_id'] ?? null,
            reference: $refund['notes']['refund_reference'] ?? null,
            amount: $refund['amount'] ?? null,
            currency: $refund['currency'] ?? null,
            failureMessage: ($refund['status'] ?? null) === 'failed' ? 'Razorpay could not complete the refund.' : null,
        );
    }

    private function client(): PendingRequest
    {
        return Http::withBasicAuth(
            (string) config('payments.gateways.razorpay.key_id'),
            (string) config('payments.gateways.razorpay.key_secret')
        )
            ->baseUrl(rtrim(config('payments.gateways.razorpay.api_url'), '/'))
            ->acceptJson()
            ->timeout(config('payments.http.timeout', 15))
            ->connectTimeout(config('payments.http.connect_timeout', 5));
    }
}
