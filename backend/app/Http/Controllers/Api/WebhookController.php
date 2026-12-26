<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Payments\Webhooks\RazorpayWebhookVerifier;
use App\Services\Payments\Webhooks\StripeWebhookVerifier;
use App\Services\Payments\Webhooks\WebhookIngestionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;
use Throwable;

class WebhookController extends Controller
{
    public function __construct(
        private readonly StripeWebhookVerifier $stripeVerifier,
        private readonly RazorpayWebhookVerifier $razorpayVerifier,
        private readonly WebhookIngestionService $ingestionService
    ) {}

    /**
     * Receive Stripe webhook.
     */
    public function stripe(Request $request): JsonResponse
    {
        return $this->handle(
            $request,
            'stripe'
        );
    }

    /**
     * Receive Razorpay webhook.
     */
    public function razorpay(Request $request): JsonResponse
    {
        return $this->handle(
            $request,
            'razorpay'
        );
    }

    /**
     * Shared webhook ingestion logic.
     */
    private function handle(
        Request $request,
        string $gateway
    ): JsonResponse {

        $maxBytes = (int) config(
            'payments.webhooks.max_payload_kb',
            256
        ) * 1024;

        $rawBody = $request->getContent();

        if (
            $rawBody === '' ||
            strlen($rawBody) > $maxBytes
        ) {
            return response()->json([
                'message' => 'Invalid webhook payload.',
            ], 400);
        }

        try {

            /*
             * Verify signature BEFORE parsing or trusting payload.
             */
            $verified = match ($gateway) {

                'stripe' => $this->stripeVerifier->verify(
                    $rawBody,
                    $request->header('Stripe-Signature')
                ),

                'razorpay' => $this->razorpayVerifier->verify(
                    $rawBody,
                    $request->header('X-Razorpay-Signature')
                ),

                default => false,
            };

            if (! $verified) {
                return response()->json([
                    'message' => 'Invalid webhook signature.',
                ], 400);
            }

            /*
             * Parse JSON only after signature verification.
             */
            $payload = json_decode(
                $rawBody,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (! is_array($payload)) {
                return response()->json([
                    'message' => 'Invalid webhook JSON.',
                ], 400);
            }

            $eventType = $payload['type']
                ?? $payload['event']
                ?? null;

            if (
                ! is_string($eventType) ||
                $eventType === ''
            ) {
                return response()->json([
                    'message' => 'Missing webhook event type.',
                ], 400);
            }

            /*
             * Stripe event ID is in the JSON payload.
             * Razorpay provides its event ID in the header.
             */
            $eventId = match ($gateway) {

                'stripe' => $payload['id'] ?? null,

                'razorpay' => $request->header(
                    'x-razorpay-event-id'
                ),

                default => null,
            };

            if (
                ! is_string($eventId) ||
                $eventId === '' ||
                strlen($eventId) > 191
            ) {
                return response()->json([
                    'message' => 'Missing or invalid webhook event ID.',
                ], 400);
            }

            $result = $this->ingestionService->ingest(
                $gateway,
                $eventId,
                $eventType,
                $payload
            );

            return response()->json([
                'message' => 'Webhook accepted.',
                'duplicate' => $result['duplicate'],
            ], 202);

        } catch (JsonException $exception) {

            return response()->json([
                'message' => 'Invalid webhook JSON.',
            ], 400);

        } catch (Throwable $exception) {

            report($exception);

            /*
             * Return 5xx so the provider can retry delivery.
             */
            return response()->json([
                'message' => 'Unable to accept webhook.',
            ], 500);
        }
    }
}
