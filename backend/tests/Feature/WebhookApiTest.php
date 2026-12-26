<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WebhookApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_stripe_webhook_is_accepted(): void
    {
        Queue::fake();

        $secret = 'whsec_test_stripe';

        config([
            'payments.webhooks.stripe.secrets' => [$secret],
            'payments.webhooks.stripe.tolerance' => 300,
        ]);

        $payload = [
            'id' => 'evt_stripe_001',
            'type' => 'payment_intent.succeeded',
            'data' => [
                'object' => [
                    'id' => 'pi_test_001',
                    'amount' => 49900,
                    'amount_received' => 49900,
                    'currency' => 'inr',
                    'metadata' => [
                        'payment_id' => '1',
                    ],
                ],
            ],
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

        $timestamp = time();

        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$rawBody,
            $secret
        );

        $response = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $rawBody
        );

        $response->assertAccepted()
            ->assertJsonPath('duplicate', false);

        $this->assertDatabaseHas('webhook_events', [
            'gateway' => 'stripe',
            'event_id' => 'evt_stripe_001',
            'event_type' => 'payment_intent.succeeded',
            'status' => 'received',
        ]);

        Queue::assertPushed(ProcessWebhookEvent::class);
    }

    public function test_invalid_stripe_signature_is_rejected(): void
    {
        config([
            'payments.webhooks.stripe.secrets' => [
                'whsec_test_stripe',
            ],
        ]);

        $rawBody = json_encode([
            'id' => 'evt_invalid_001',
            'type' => 'payment_intent.succeeded',
            'data' => [
                'object' => [],
            ],
        ], JSON_THROW_ON_ERROR);

        $response = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => 't='.time().',v1='.str_repeat('a', 64),
            ],
            $rawBody
        );

        $response->assertStatus(400);

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_old_stripe_signature_is_rejected(): void
    {
        config([
            'payments.webhooks.stripe.secrets' => [
                'whsec_test_stripe',
            ],
            'payments.webhooks.stripe.tolerance' => 300,
        ]);

        $rawBody = '{"id":"evt_old","type":"test.event"}';

        $timestamp = time() - 600;

        $signature = hash_hmac(
            'sha256',
            $timestamp.'.'.$rawBody,
            'whsec_test_stripe'
        );

        $response = $this->call(
            'POST',
            '/api/webhooks/stripe',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $rawBody
        );

        $response->assertStatus(400);
    }

    public function test_valid_razorpay_webhook_is_accepted(): void
    {
        Queue::fake();

        $secret = 'razorpay_webhook_test_secret';

        config([
            'payments.webhooks.razorpay.secrets' => [$secret],
        ]);

        $payload = [
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_razorpay_001',
                        'order_id' => 'order_razorpay_001',
                        'amount' => 49900,
                        'currency' => 'INR',
                        'method' => 'upi',
                    ],
                ],
            ],
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

        $signature = hash_hmac(
            'sha256',
            $rawBody,
            $secret
        );

        $response = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
                'HTTP_X_RAZORPAY_EVENT_ID' => 'event_razorpay_001',
            ],
            $rawBody
        );

        $response->assertAccepted()
            ->assertJsonPath('duplicate', false);

        $this->assertDatabaseHas('webhook_events', [
            'gateway' => 'razorpay',
            'event_id' => 'event_razorpay_001',
            'event_type' => 'payment.captured',
            'status' => 'received',
        ]);

        Queue::assertPushed(ProcessWebhookEvent::class);
    }

    public function test_invalid_razorpay_signature_is_rejected(): void
    {
        config([
            'payments.webhooks.razorpay.secrets' => [
                'razorpay_webhook_test_secret',
            ],
        ]);

        $rawBody = '{"event":"payment.captured"}';

        $response = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_RAZORPAY_SIGNATURE' => str_repeat('a', 64),
                'HTTP_X_RAZORPAY_EVENT_ID' => 'event_invalid_001',
            ],
            $rawBody
        );

        $response->assertStatus(400);

        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_duplicate_razorpay_event_is_not_stored_twice(): void
    {
        Queue::fake();

        $secret = 'razorpay_webhook_test_secret';

        config([
            'payments.webhooks.razorpay.secrets' => [$secret],
        ]);

        $payload = [
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_duplicate_001',
                        'order_id' => 'order_duplicate_001',
                        'amount' => 49900,
                        'currency' => 'INR',
                    ],
                ],
            ],
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);

        $signature = hash_hmac(
            'sha256',
            $rawBody,
            $secret
        );

        $headers = [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature,
            'HTTP_X_RAZORPAY_EVENT_ID' => 'event_duplicate_001',
        ];

        $first = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            $headers,
            $rawBody
        );

        $first->assertAccepted()
            ->assertJsonPath('duplicate', false);

        $second = $this->call(
            'POST',
            '/api/webhooks/razorpay',
            [],
            [],
            [],
            $headers,
            $rawBody
        );

        $second->assertAccepted()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('webhook_events', 1);

        Queue::assertPushed(ProcessWebhookEvent::class);
    }
}
