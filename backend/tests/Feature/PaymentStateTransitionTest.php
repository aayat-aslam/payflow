<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEvent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Payments\Webhooks\PaymentStateTransitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentStateTransitionTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Order $order;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->order = Order::create([
            'user_id' => $this->user->id,
            'order_number' => 'PF-WEBHOOK-001',
            'status' => 'pending_payment',
            'subtotal_amount' => 49900,
            'tax_amount' => 0,
            'total_amount' => 49900,
            'currency' => 'INR',
        ]);

        $this->payment = Payment::create([
            'order_id' => $this->order->id,
            'user_id' => $this->user->id,
            'payment_reference' => 'PF-PAYMENT-WEBHOOK-001',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_test_001',
            'idempotency_key' => 'webhook-test-001',
            'amount' => 49900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);
    }

    public function test_captured_payment_completes_order(): void
    {
        $event = $this->createEvent(
            'event_success_001',
            'payment.captured',
            $this->capturedPayload()
        );

        app(ProcessWebhookEvent::class, [
            'webhookEventId' => $event->id,
        ])->handle(
            app(PaymentStateTransitionService::class)
        );

        $this->payment->refresh();
        $this->order->refresh();

        $this->assertSame(
            'succeeded',
            $this->payment->status
        );

        $this->assertNotNull($this->payment->paid_at);

        $this->assertSame(
            'completed',
            $this->order->status
        );

        $this->assertDatabaseHas('webhook_events', [
            'id' => $event->id,
            'status' => 'processed',
        ]);
    }

    public function test_failure_does_not_complete_order(): void
    {
        $payload = [
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_failed_001',
                        'order_id' => 'order_test_001',
                        'amount' => 49900,
                        'currency' => 'INR',
                        'error_code' => 'BAD_REQUEST_ERROR',
                        'error_description' => 'Payment declined',
                    ],
                ],
            ],
        ];

        $event = $this->createEvent(
            'event_failed_001',
            'payment.failed',
            $payload
        );

        app(ProcessWebhookEvent::class, [
            'webhookEventId' => $event->id,
        ])->handle(
            app(PaymentStateTransitionService::class)
        );

        $this->payment->refresh();
        $this->order->refresh();

        $this->assertSame('failed', $this->payment->status);

        $this->assertSame(
            'pending_payment',
            $this->order->status
        );
    }

    public function test_late_failure_does_not_downgrade_successful_payment(): void
    {
        $this->payment->update([
            'status' => 'succeeded',
            'paid_at' => now(),
            'gateway_payment_id' => 'pay_success_001',
        ]);

        $event = $this->createEvent(
            'event_late_failure_001',
            'payment.failed',
            [
                'payload' => [
                    'payment' => [
                        'entity' => [
                            'id' => 'pay_success_001',
                            'order_id' => 'order_test_001',
                            'amount' => 49900,
                            'currency' => 'INR',
                        ],
                    ],
                ],
            ]
        );

        app(ProcessWebhookEvent::class, [
            'webhookEventId' => $event->id,
        ])->handle(
            app(PaymentStateTransitionService::class)
        );

        $this->payment->refresh();

        $this->assertSame('succeeded', $this->payment->status);
    }

    public function test_success_with_wrong_amount_is_rejected(): void
    {
        $event = $this->createEvent(
            'event_wrong_amount_001',
            'payment.captured',
            [
                'payload' => [
                    'payment' => [
                        'entity' => [
                            'id' => 'pay_wrong_amount_001',
                            'order_id' => 'order_test_001',
                            'amount' => 100,
                            'currency' => 'INR',
                        ],
                    ],
                ],
            ]
        );

        try {
            app(ProcessWebhookEvent::class, [
                'webhookEventId' => $event->id,
            ])->handle(
                app(PaymentStateTransitionService::class)
            );

            $this->fail('Expected payment amount mismatch exception.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'amount or currency',
                $exception->getMessage()
            );
        }

        $this->payment->refresh();

        $this->assertSame('pending', $this->payment->status);

        $this->assertSame(
            'pending_payment',
            $this->order->fresh()->status
        );
    }

    public function test_stripe_event_for_another_intent_does_not_complete_order(): void
    {
        $this->useStripe('pi_current');

        // Same local payment ID and amount, but from an older database.
        try {
            $this->applyStripeSuccess('pi_from_old_database', 'PF-OLD-REFERENCE');

            $this->fail('Expected the event not to match a payment.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('could not be matched', $exception->getMessage());
        }

        $this->assertSame('pending', $this->payment->fresh()->status);
        $this->assertSame('pending_payment', $this->order->fresh()->status);
    }

    public function test_stripe_event_with_mismatched_intent_is_rejected(): void
    {
        $this->useStripe('pi_current');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('does not match payment');

        $this->applyStripeSuccess('pi_different', $this->payment->payment_reference);
    }

    public function test_stripe_success_completes_order_and_saves_payment_id(): void
    {
        $this->useStripe('pi_current');

        $this->applyStripeSuccess('pi_current', $this->payment->payment_reference);

        $this->assertSame('succeeded', $this->payment->fresh()->status);
        $this->assertSame('pi_current', $this->payment->fresh()->gateway_payment_id);
        $this->assertSame('completed', $this->order->fresh()->status);
    }

    public function test_success_after_timeout_is_matched_by_reference(): void
    {
        // The provider's response was lost, so its ID was never saved.
        $this->useStripe(null);
        $this->payment->update(['status' => 'initiated']);

        $this->applyStripeSuccess('pi_after_timeout', $this->payment->payment_reference);

        $this->assertSame('succeeded', $this->payment->fresh()->status);
        $this->assertSame('pi_after_timeout', $this->payment->fresh()->gateway_order_id);
    }

    public function test_captured_payment_saves_razorpay_payment_id(): void
    {
        $this->transitions()->apply('razorpay', 'payment.captured', $this->capturedPayload());

        $this->assertSame('pay_success_001', $this->payment->fresh()->gateway_payment_id);
    }

    #[DataProvider('refundedStatuses')]
    public function test_late_success_does_not_undo_a_refund(string $status): void
    {
        $this->payment->update(['status' => $status]);

        $this->transitions()->apply('razorpay', 'order.paid', $this->capturedPayload());

        $this->assertSame($status, $this->payment->fresh()->status);
    }

    public static function refundedStatuses(): array
    {
        return [['refunded'], ['partially_refunded']];
    }

    public function test_unrelated_event_is_processed_without_error(): void
    {
        $event = $this->createEvent('event_unrelated_001', 'customer.created', [
            'data' => ['object' => ['id' => 'cus_001']],
        ]);

        (new ProcessWebhookEvent($event->id))->handle($this->transitions());

        $this->assertSame('processed', $event->fresh()->status);
        $this->assertSame('pending', $this->payment->fresh()->status);
    }

    private function transitions(): PaymentStateTransitionService
    {
        return app(PaymentStateTransitionService::class);
    }

    private function useStripe(?string $paymentIntentId): void
    {
        $this->payment->update([
            'gateway' => 'stripe',
            'gateway_order_id' => $paymentIntentId,
        ]);
    }

    private function applyStripeSuccess(string $paymentIntentId, string $reference): void
    {
        $this->transitions()->apply('stripe', 'payment_intent.succeeded', [
            'data' => [
                'object' => [
                    'id' => $paymentIntentId,
                    'amount' => 49900,
                    'amount_received' => 49900,
                    'currency' => 'inr',
                    'metadata' => [
                        'payment_id' => (string) $this->payment->id,
                        'payment_reference' => $reference,
                    ],
                ],
            ],
        ]);
    }

    private function createEvent(
        string $eventId,
        string $eventType,
        array $payload
    ) {
        return WebhookEvent::create([
            'gateway' => 'razorpay',
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => $payload,
            'signature_verified_at' => now(),
            'status' => 'received',
            'received_at' => now(),
        ]);
    }

    private function capturedPayload(): array
    {
        return [
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_success_001',
                        'order_id' => 'order_test_001',
                        'amount' => 49900,
                        'currency' => 'INR',
                        'method' => 'upi',
                    ],
                ],
            ],
        ];
    }
}
