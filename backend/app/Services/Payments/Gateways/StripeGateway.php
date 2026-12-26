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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StripeGateway implements PaymentGatewayInterface
{
    public function createPayment(
        Payment $payment,
        Order $order
    ): GatewayPaymentResult {
        $secretKey = config('payments.gateways.stripe.secret_key');

        if (empty($secretKey)) {
            throw new PaymentNotCreatedException(
                'Stripe credentials are not configured.'
            );
        }

        $baseUrl = rtrim(config('payments.gateways.stripe.api_url'), '/');

        try {
            $response = Http::withToken($secretKey)
                ->acceptJson()
                ->asForm()
                // Retrying the same payment returns the same payment intent.
                ->withHeaders([
                    'Idempotency-Key' => $payment->payment_reference,
                ])
                ->timeout(config('payments.http.timeout', 15))
                ->connectTimeout(config('payments.http.connect_timeout', 5))
                ->post($baseUrl.'/payment_intents', [
                    'amount' => (string) $payment->amount,
                    'currency' => strtolower($payment->currency),
                    // Stripe expects the text "true" in form requests.
                    'automatic_payment_methods' => ['enabled' => 'true'],
                    'metadata' => [
                        'order_id' => (string) $order->id,
                        'payment_id' => (string) $payment->id,
                        'payment_reference' => $payment->payment_reference,
                    ],
                ]);

            $response->throw();
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException(
                'Unable to connect to Stripe. Reconcile the payment before retrying.',
                previous: $exception
            );
        } catch (RequestException $exception) {
            Log::error('Stripe payment intent creation failed.', [
                'payment_reference' => $payment->payment_reference,
                'status' => $exception->response->status(),
                'error' => $exception->response->json('error'),
            ]);

            $message = 'Stripe could not create the payment.';

            // These errors mean the request was refused. For any other error
            // the payment may exist, so it has to be checked first.
            if ($exception->response->clientError() && ! in_array($exception->response->status(), [408, 409], true)) {
                throw new PaymentNotCreatedException($message, previous: $exception);
            }

            throw new PaymentGatewayException($message, previous: $exception);
        }

        $data = $response->json();

        if (empty($data['id']) || empty($data['client_secret'])) {
            throw new PaymentGatewayException(
                'Stripe returned an invalid payment intent response.'
            );
        }

        return new GatewayPaymentResult(
            gateway: 'stripe',
            gatewayOrderId: $data['id'],
            gatewayPaymentId: null,
            status: Payment::STATUS_PENDING,
            clientSecret: $data['client_secret'],
            publicKey: config('payments.gateways.stripe.publishable_key'),
            // The client secret must not be stored with the raw response.
            rawResponse: Arr::except($data, 'client_secret'),
        );
    }

    public function findResult(Payment $payment): ?array
    {
        $intent = Http::withToken((string) config('payments.gateways.stripe.secret_key'))
            ->acceptJson()
            ->timeout(config('payments.http.timeout', 15))
            ->connectTimeout(config('payments.http.connect_timeout', 5))
            ->get(
                rtrim(config('payments.gateways.stripe.api_url'), '/').
                '/payment_intents/'.$payment->gateway_order_id
            )
            ->throw()
            ->json();

        $eventType = match ($intent['status'] ?? null) {
            'succeeded' => 'payment_intent.succeeded',
            'canceled' => 'payment_intent.canceled',
            default => null,
        };

        return $eventType
            ? [$eventType, ['data' => ['object' => $intent]]]
            : null;
    }

    public function cancel(Payment $payment): ?array
    {
        $response = Http::withToken((string) config('payments.gateways.stripe.secret_key'))
            ->acceptJson()
            ->asForm()
            ->timeout(config('payments.http.timeout', 15))
            ->connectTimeout(config('payments.http.connect_timeout', 5))
            ->post(
                rtrim(config('payments.gateways.stripe.api_url'), '/').
                '/payment_intents/'.$payment->gateway_order_id.'/cancel',
                ['cancellation_reason' => 'abandoned']
            );

        // Stripe refuses when the payment has just succeeded or is processing.
        if ($response->status() === 400) {
            return null;
        }

        $intent = $response->throw()->json();

        return ($intent['status'] ?? null) === 'canceled'
            ? ['payment_intent.canceled', ['data' => ['object' => $intent]]]
            : null;
    }
}
