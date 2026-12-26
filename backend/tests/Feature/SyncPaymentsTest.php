<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        config([
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
            'payments.gateways.stripe.api_url' => 'https://api.stripe.com/v1',
        ]);
    }

    public function test_captured_razorpay_payment_completes_order(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', [
            ['id' => 'pay_declined', 'status' => 'failed'],
            ['id' => 'pay_captured', 'status' => 'captured'],
        ]);

        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('pay_captured', $payment->fresh()->gateway_payment_id);
        $this->assertSame('completed', $payment->order->fresh()->status);
    }

    public function test_unpaid_payment_stays_open(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', [
            ['id' => 'pay_declined', 'status' => 'failed'],
            ['id' => 'pay_authorized', 'status' => 'authorized'],
        ]);

        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending_payment', $payment->order->fresh()->status);
    }

    public function test_wrong_amount_does_not_complete_order(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', [
            ['id' => 'pay_captured', 'status' => 'captured', 'amount' => 100],
        ]);

        $this->artisan('payments:sync')->assertFailed();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('pending_payment', $payment->order->fresh()->status);
    }

    public function test_stripe_payments_are_updated(): void
    {
        $paid = $this->createPayment('stripe', 'pi_paid');
        $cancelled = $this->createPayment('stripe', 'pi_cancelled');
        $open = $this->createPayment('stripe', 'pi_open');

        Http::fake([
            '*/payment_intents/pi_paid' => Http::response($this->intent('pi_paid', 'succeeded')),
            '*/payment_intents/pi_cancelled' => Http::response($this->intent('pi_cancelled', 'canceled')),
            '*/payment_intents/pi_open' => Http::response($this->intent('pi_open', 'requires_payment_method')),
        ]);

        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('succeeded', $paid->fresh()->status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
        $this->assertSame('pending', $open->fresh()->status);
    }

    public function test_one_provider_error_does_not_stop_other_payments(): void
    {
        $broken = $this->createPayment('stripe', 'pi_broken');
        $paid = $this->createPayment('stripe', 'pi_paid');

        Http::fake([
            '*/payment_intents/pi_broken' => Http::response([], 500),
            '*/payment_intents/pi_paid' => Http::response($this->intent('pi_paid', 'succeeded')),
        ]);

        $this->artisan('payments:sync')->assertFailed();

        $this->assertSame('pending', $broken->fresh()->status);
        $this->assertSame('succeeded', $paid->fresh()->status);
    }

    public function test_order_option_checks_only_that_order(): void
    {
        $other = $this->createPayment('razorpay', 'order_other');
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', [
            ['id' => 'pay_captured', 'status' => 'captured'],
        ]);

        $this->artisan('payments:sync', ['--order' => (string) $payment->order_id])
            ->assertSuccessful();

        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('pending', $other->fresh()->status);

        $this->artisan('payments:sync', ['--order' => 'abc'])->assertExitCode(2);

        Http::assertSentCount(1);
    }

    public function test_finished_and_unidentified_payments_are_not_requested(): void
    {
        Http::fake();

        $this->createPayment('razorpay', 'order_done')->update(['status' => 'succeeded']);
        $unknown = $this->createPayment('razorpay', null);

        $this->artisan('payments:sync')
            ->expectsOutputToContain('no provider ID saved')
            ->assertSuccessful();

        $this->assertSame('pending', $unknown->fresh()->status);

        Http::assertNothingSent();
    }

    public function test_customer_page_check_completes_order(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', [
            ['id' => 'pay_captured', 'status' => 'captured'],
        ]);

        $this->actingAs($payment->user, 'api')
            ->postJson("/api/v1/payments/{$payment->id}/sync")
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded');

        $this->assertSame('completed', $payment->order->fresh()->status);
    }

    public function test_page_check_limits_requests_to_the_provider(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->fakeRazorpay('order_001', []);

        $this->actingAs($payment->user, 'api');

        $url = "/api/v1/payments/{$payment->id}/sync";

        $this->postJson($url)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->postJson($url)->assertOk();

        Http::assertSentCount(1);

        $this->travel(5)->seconds();

        $this->postJson($url)->assertOk();

        Http::assertSentCount(2);
    }

    public function test_page_check_survives_a_provider_error(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        Http::fake(['*' => Http::response([], 500)]);

        $this->actingAs($payment->user, 'api')
            ->postJson("/api/v1/payments/{$payment->id}/sync")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_customer_cannot_check_another_users_payment(): void
    {
        $payment = $this->createPayment('razorpay', 'order_001');

        $this->actingAs(User::factory()->create(), 'api')
            ->postJson("/api/v1/payments/{$payment->id}/sync")
            ->assertNotFound();
    }

    private function createPayment(string $gateway, ?string $gatewayOrderId): Payment
    {
        $user = User::factory()->create();

        $order = Order::create([
            'user_id' => $user->id,
            'order_number' => 'PF-SYNC-'.$user->id,
            'status' => 'pending_payment',
            'subtotal_amount' => 49900,
            'tax_amount' => 0,
            'total_amount' => 49900,
            'currency' => 'INR',
        ]);

        return Payment::create([
            'order_id' => $order->id,
            'user_id' => $user->id,
            'payment_reference' => 'PF-SYNC-PAYMENT-'.$user->id,
            'gateway' => $gateway,
            'gateway_order_id' => $gatewayOrderId,
            'idempotency_key' => 'sync-'.$user->id,
            'amount' => 49900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);
    }

    private function fakeRazorpay(string $orderId, array $payments): void
    {
        Http::fake([
            "*/orders/{$orderId}/payments" => Http::response([
                'items' => array_map(fn (array $payment) => $payment + [
                    'order_id' => $orderId,
                    'amount' => 49900,
                    'currency' => 'INR',
                    'method' => 'upi',
                ], $payments),
            ]),
        ]);
    }

    private function intent(string $id, string $status): array
    {
        return [
            'id' => $id,
            'status' => $status,
            'amount' => 49900,
            'amount_received' => $status === 'succeeded' ? 49900 : 0,
            'currency' => 'inr',
        ];
    }
}
