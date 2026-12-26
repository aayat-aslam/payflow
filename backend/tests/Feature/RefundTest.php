<?php

namespace Tests\Feature;

use App\Jobs\ProcessWebhookEvent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class RefundTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
            'payments.gateways.stripe.api_url' => 'https://api.stripe.com/v1',
        ]);

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($this->admin, 'api');
    }

    public function test_partial_then_full_razorpay_refund(): void
    {
        $payment = $this->paid('razorpay');
        $this->fakeRazorpayRefunds();

        $this->refund($payment, 20000)
            ->assertCreated()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.created_by', $this->admin->name);

        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertSame(20000, $payment->fresh()->refunded_amount);

        $this->refund($payment, 29900)->assertCreated();

        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame(49900, $payment->fresh()->refunded_amount);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.razorpay.com/v1/payments/pay_1/refund'
            && $request['amount'] === 20000
            && $request->hasHeader('X-Refund-Idempotency', $request['notes']['refund_reference']));
    }

    public function test_stripe_refund_uses_the_payment_intent(): void
    {
        $payment = $this->paid('stripe');

        Http::fake(['https://api.stripe.com/v1/refunds' => Http::response([
            'id' => 're_1', 'status' => 'succeeded', 'amount' => 49900, 'currency' => 'inr', 'payment_intent' => 'pi_1',
        ])]);

        $this->refund($payment, 49900)->assertCreated()->assertJsonPath('data.status', 'succeeded');

        $this->assertSame('refunded', $payment->fresh()->status);

        Http::assertSent(fn (Request $request) => $request['payment_intent'] === 'pi_1'
            && $request['amount'] === '49900'
            && $request->hasHeader('Idempotency-Key', Refund::sole()->refund_reference));
    }

    public function test_repeating_a_request_refunds_once(): void
    {
        $payment = $this->paid('razorpay');
        $this->fakeRazorpayRefunds();

        $first = $this->refund($payment, 10000, 'same-key')->assertCreated()->json('data.id');

        $this->refund($payment, 10000, 'same-key')->assertOk()->assertJsonPath('data.id', $first);
        $this->refund($payment, 20000, 'same-key')->assertConflict();

        Http::assertSentCount(1);
        $this->assertSame(10000, $payment->fresh()->refunded_amount);
    }

    public function test_cannot_refund_more_than_was_paid(): void
    {
        $payment = $this->paid('razorpay');

        // A pending refund may still go through, so it counts too.
        Refund::factory()->for($payment)->create(['amount' => 40000]);
        Refund::factory()->for($payment)->create(['amount' => 40000, 'status' => 'failed']);

        $this->refund($payment, 9901)->assertConflict();

        Http::assertNothingSent();
        $this->assertSame(2, Refund::count());
    }

    public function test_only_paid_payments_can_be_refunded(): void
    {
        $this->refund(Payment::factory()->create(), 100)->assertConflict();

        Http::assertNothingSent();
    }

    public function test_amount_reason_and_key_are_required(): void
    {
        $payment = $this->paid('razorpay');

        $this->postJson("/api/v1/admin/payments/{$payment->id}/refunds", ['amount' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'reason', 'idempotency_key']);
    }

    public function test_refused_refund_fails_and_can_be_tried_again(): void
    {
        $payment = $this->paid('razorpay');

        Http::fake(['*' => Http::response(['error' => ['description' => 'Your account does not have enough balance.']], 400)]);

        $this->refund($payment, 49900)
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.failure_message', 'Your account does not have enough balance.');

        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame(49900, $payment->fresh()->refundableAmount());
    }

    #[DataProvider('unknownResults')]
    public function test_unknown_result_stays_pending_until_checked(?int $status): void
    {
        $payment = $this->paid('razorpay');

        Http::fake([
            '*/refund' => $status
                ? Http::response([], $status)
                : fn () => throw new ConnectionException('Timed out'),
            '*/refunds*' => fn () => Http::response(['items' => [[
                'id' => 'rfnd_1', 'status' => 'processed', 'amount' => 49900, 'currency' => 'INR',
                'payment_id' => 'pay_1', 'notes' => ['refund_reference' => Refund::sole()->refund_reference],
            ]]]),
        ]);

        $this->refund($payment, 49900)->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame('succeeded', $payment->fresh()->status);

        $this->postJson("/api/v1/admin/payments/{$payment->id}/sync")
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded')
            ->assertJsonPath('data.refunds.0.status', 'succeeded');
    }

    public static function unknownResults(): array
    {
        return ['timeout' => [null], 'server error' => [500], 'still in progress' => [409]];
    }

    public function test_refund_the_provider_never_received_fails_after_a_while(): void
    {
        $refund = Refund::factory()->for($this->paid('razorpay'))->create();

        Http::fake(['*' => Http::response(['items' => []])]);

        $this->artisan('refunds:sync')->assertSuccessful();
        $this->assertSame('pending', $refund->fresh()->status);

        $this->travel(16)->minutes();

        $this->artisan('refunds:sync')->assertSuccessful();
        $this->assertSame('failed', $refund->fresh()->status);
    }

    public function test_webhook_adds_a_refund_made_in_the_provider_dashboard(): void
    {
        $payment = $this->paid('stripe');

        $this->webhook('stripe', 'refund.created', $this->stripeRefund('pending'));
        $this->assertSame('succeeded', $payment->fresh()->status);

        $this->webhook('stripe', 'refund.updated', $this->stripeRefund('succeeded'));
        // Late events don't undo it.
        $this->webhook('stripe', 'refund.updated', $this->stripeRefund('pending'));

        $this->assertSame('partially_refunded', $payment->fresh()->status);
        $this->assertSame(10000, $payment->fresh()->refunded_amount);
        $this->assertNull(Refund::sole()->created_by);

        // The customer's bank can still return the money.
        $this->webhook('stripe', 'refund.failed', $this->stripeRefund('failed'));
        $this->webhook('stripe', 'refund.updated', $this->stripeRefund('succeeded'));

        $this->assertSame('failed', Refund::sole()->status);
        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame(0, $payment->fresh()->refunded_amount);
    }

    public function test_webhook_completes_a_refund_started_here(): void
    {
        $payment = $this->paid('razorpay');
        $refund = Refund::factory()->for($payment)->create(['amount' => 49900]);

        $this->webhook('razorpay', 'refund.processed', $this->razorpayRefund($refund->refund_reference));

        $this->assertSame('succeeded', $refund->fresh()->status);
        $this->assertSame('rfnd_9', $refund->fresh()->gateway_refund_id);
        $this->assertSame('refunded', $payment->fresh()->status);
    }

    public function test_automatic_refund_of_an_uncaptured_payment_is_ignored(): void
    {
        $this->webhook('razorpay', 'refund.created', $this->razorpayRefund(null, captured: false));

        $this->assertSame(0, Refund::count());
    }

    public function test_refund_with_a_wrong_amount_is_not_applied(): void
    {
        $payment = $this->paid('razorpay');
        $refund = Refund::factory()->for($payment)->create(['amount' => 10000]);

        $this->assertThrows(
            fn () => $this->webhook('razorpay', 'refund.processed', $this->razorpayRefund($refund->refund_reference)),
            RuntimeException::class
        );

        $this->assertSame('pending', $refund->fresh()->status);
        $this->assertSame('succeeded', $payment->fresh()->status);
    }

    public function test_refund_before_the_payment_is_confirmed_is_retried(): void
    {
        $this->assertThrows(
            fn () => $this->webhook('stripe', 'refund.created', $this->stripeRefund('succeeded')),
            RuntimeException::class
        );
    }

    private function paid(string $gateway): Payment
    {
        return Payment::factory()->for(Order::factory()->state(['status' => 'completed']))->create([
            'gateway' => $gateway,
            'gateway_order_id' => $gateway === 'stripe' ? 'pi_1' : 'order_1',
            'gateway_payment_id' => $gateway === 'stripe' ? 'pi_1' : 'pay_1',
            'status' => 'succeeded',
            'paid_at' => now(),
        ]);
    }

    private function refund(Payment $payment, int $amount, ?string $key = null): TestResponse
    {
        return $this->postJson(
            "/api/v1/admin/payments/{$payment->id}/refunds",
            ['amount' => $amount, 'reason' => 'Customer asked'],
            ['Idempotency-Key' => $key ?? fake()->uuid()]
        );
    }

    private function fakeRazorpayRefunds(): void
    {
        $count = 0;

        Http::fake(['*/refund' => function (Request $request) use (&$count) {
            return Http::response([
                'id' => 'rfnd_'.++$count, 'status' => 'processed', 'amount' => $request['amount'],
                'currency' => 'INR', 'payment_id' => 'pay_1', 'notes' => $request['notes'],
            ]);
        }]);
    }

    private function webhook(string $gateway, string $type, array $payload): void
    {
        $event = WebhookEvent::create([
            'gateway' => $gateway,
            'event_id' => fake()->uuid(),
            'event_type' => $type,
            'payload' => $payload,
            'status' => WebhookEvent::STATUS_RECEIVED,
        ]);

        app()->call([new ProcessWebhookEvent($event->id), 'handle']);
    }

    private function stripeRefund(string $status): array
    {
        return ['data' => ['object' => [
            'id' => 're_9', 'status' => $status, 'amount' => 10000, 'currency' => 'inr', 'payment_intent' => 'pi_1',
        ]]];
    }

    private function razorpayRefund(?string $reference, bool $captured = true): array
    {
        return ['payload' => [
            'refund' => ['entity' => [
                'id' => 'rfnd_9', 'status' => 'processed', 'amount' => 49900, 'currency' => 'INR',
                'payment_id' => 'pay_1', 'notes' => $reference ? ['refund_reference' => $reference] : [],
            ]],
            'payment' => ['entity' => ['id' => 'pay_1', 'captured' => $captured]],
        ]];
    }
}
