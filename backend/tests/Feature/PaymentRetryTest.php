<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentRetryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentRetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_payment_can_be_retried(): void
    {
        $user = User::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending_payment',
        ]);

        Payment::factory()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'status' => 'failed',
            'attempt_number' => 1,
        ]);

        $nextAttempt = app(PaymentRetryPolicy::class)
            ->validate($order);

        $this->assertSame(2, $nextAttempt);
    }

    public function test_pending_payment_cannot_be_retried(): void
    {
        $user = User::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending_payment',
        ]);

        Payment::factory()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'status' => 'pending',
            'attempt_number' => 1,
        ]);

        $this->expectException(ValidationException::class);

        app(PaymentRetryPolicy::class)->validate($order);
    }

    public function test_successful_payment_cannot_be_retried(): void
    {
        $user = User::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'completed',
        ]);

        Payment::factory()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'status' => 'succeeded',
            'attempt_number' => 1,
        ]);

        $this->expectException(ValidationException::class);

        app(PaymentRetryPolicy::class)->validate($order);
    }

    public function test_maximum_attempts_are_enforced(): void
    {
        $user = User::factory()->create();

        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending_payment',
        ]);

        foreach ([1, 2, 3] as $attempt) {
            Payment::factory()->create([
                'user_id' => $user->id,
                'order_id' => $order->id,
                'status' => 'failed',
                'attempt_number' => $attempt,
            ]);
        }

        $this->expectException(ValidationException::class);

        app(PaymentRetryPolicy::class)->validate($order);
    }

    public function test_retry_starts_a_new_payment(): void
    {
        $failed = Payment::factory()->create(['status' => 'cancelled']);

        $this->fakeRazorpay();

        $url = "/api/v1/orders/{$failed->order_id}/payments/retry";

        $this->actingAs($failed->user, 'api')
            ->withHeader('Idempotency-Key', 'retry-001');

        $id = $this->postJson($url, ['gateway' => 'razorpay'])
            ->assertCreated()
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.checkout.gateway_order_id', 'order_retry')
            ->assertJsonMissingPath('data.payment.gateway_client_secret')
            ->json('data.payment.id');

        $this->assertSame(2, Payment::findOrFail($id)->attempt_number);

        // A repeated click returns the same payment.
        $this->postJson($url, ['gateway' => 'razorpay'])
            ->assertOk()
            ->assertJsonPath('data.payment.id', $id);

        // A different request can't start a second active payment.
        $this->withHeader('Idempotency-Key', 'retry-002')
            ->postJson($url, ['gateway' => 'razorpay'])
            ->assertStatus(409);

        $this->assertDatabaseCount('payments', 2);
    }

    public function test_attempt_limit_applies_to_every_new_payment(): void
    {
        $order = Order::factory()->create();

        Payment::factory()->count(3)->for($order)->create(['status' => 'cancelled']);

        Http::preventStrayRequests();

        $this->actingAs($order->user, 'api')->withHeader('Idempotency-Key', 'limit-001');

        foreach (['payments', 'payments/retry'] as $path) {
            $this->postJson("/api/v1/orders/{$order->id}/{$path}", ['gateway' => 'razorpay'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('payment');
        }
    }

    public function test_provider_refusals_do_not_use_up_attempts(): void
    {
        $order = Order::factory()->create();

        config(['payments.gateways.razorpay.key_id' => null]);

        $this->actingAs($order->user, 'api');

        $url = "/api/v1/orders/{$order->id}/payments/retry";

        foreach (range(1, 4) as $try) {
            $this->withHeader('Idempotency-Key', "refused-{$try}")
                ->postJson($url, ['gateway' => 'razorpay'])
                ->assertStatus(502)
                ->assertJsonPath('code', 'PAYMENT_NOT_CREATED');
        }

        $this->fakeRazorpay();

        $this->withHeader('Idempotency-Key', 'refused-5')
            ->postJson($url, ['gateway' => 'razorpay'])
            ->assertCreated();
    }

    public function test_lost_provider_reply_keeps_the_payment_record(): void
    {
        $order = Order::factory()->create();

        $this->fakeRazorpay(500);

        $this->actingAs($order->user, 'api')
            ->withHeader('Idempotency-Key', 'lost-001')
            ->postJson("/api/v1/orders/{$order->id}/payments/retry", ['gateway' => 'razorpay'])
            ->assertStatus(502);

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'initiated',
        ]);
    }

    public function test_retry_needs_a_key_and_the_customers_own_order(): void
    {
        $order = Order::factory()->create();

        $url = "/api/v1/orders/{$order->id}/payments/retry";

        $this->actingAs($order->user, 'api')
            ->postJson($url, ['gateway' => 'razorpay'])
            ->assertUnprocessable();

        $this->actingAs(User::factory()->create(), 'api')
            ->withHeader('Idempotency-Key', 'other-001')
            ->postJson($url, ['gateway' => 'razorpay'])
            ->assertNotFound();
    }

    private function fakeRazorpay(int $status = 200): void
    {
        config([
            'payments.gateways.razorpay.key_id' => 'rzp_test_key',
            'payments.gateways.razorpay.key_secret' => 'rzp_test_secret',
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
        ]);

        Http::fake([
            'api.razorpay.com/*' => Http::response(['id' => 'order_retry'], $status),
        ]);
    }
}
