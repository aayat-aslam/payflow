<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentRetryPolicy;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExpireAbandonedCheckoutsTest extends TestCase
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

    public function test_unpaid_stripe_payment_is_cancelled(): void
    {
        $payment = $this->abandoned('stripe', 'pi_1');

        Http::fake([
            '*/payment_intents/pi_1/cancel' => Http::response($this->intent('canceled')),
            '*/payment_intents/pi_1' => Http::response($this->intent('requires_payment_method')),
        ]);

        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $payment->refresh();

        $this->assertSame('cancelled', $payment->status);
        $this->assertSame('expired', $payment->checkout_status);
        $this->assertNotNull($payment->abandoned_at);
        $this->assertSame('pending_payment', $payment->order->status);

        // Abandoning a checkout does not use up an attempt.
        Payment::factory()->count(2)->for($payment->order)->create(['status' => 'cancelled']);

        $this->assertIsInt(app(PaymentRetryPolicy::class)->validate($payment->order));
    }

    public function test_unpaid_razorpay_payment_expires_but_stays_open(): void
    {
        $payment = $this->abandoned('razorpay', 'order_1');

        Http::fake(['*/orders/order_1/payments' => Http::response(['items' => []])]);

        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('expired', $payment->fresh()->checkout_status);

        // Not checked again on the next run.
        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        Http::assertSentCount(1);
    }

    public function test_paid_payment_completes_the_order_instead(): void
    {
        $payment = $this->abandoned('stripe', 'pi_1');

        Http::fake(['*/payment_intents/pi_1' => Http::response($this->intent('succeeded'))]);

        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->assertSame('succeeded', $payment->fresh()->status);
        $this->assertSame('active', $payment->fresh()->checkout_status);
        $this->assertSame('completed', $payment->order->fresh()->status);
    }

    public function test_payment_stripe_refuses_to_cancel_stays_open(): void
    {
        $payment = $this->abandoned('stripe', 'pi_1');

        Http::fake([
            '*/payment_intents/pi_1/cancel' => Http::response(['error' => []], 400),
            '*/payment_intents/pi_1' => Http::response($this->intent('processing')),
        ]);

        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_provider_error_changes_nothing_and_does_not_stop_others(): void
    {
        $broken = $this->abandoned('stripe', 'pi_broken');
        $other = $this->abandoned('razorpay', 'order_1');

        Http::fake([
            '*/payment_intents/pi_broken' => Http::response([], 500),
            '*/orders/order_1/payments' => Http::response(['items' => []]),
        ]);

        $this->artisan('payments:expire-checkouts')->assertFailed();

        $this->assertSame('pending', $broken->fresh()->status);
        $this->assertSame('active', $broken->fresh()->checkout_status);
        $this->assertSame('expired', $other->fresh()->checkout_status);
    }

    public function test_recent_checkout_is_left_alone(): void
    {
        $payment = $this->abandoned('stripe', 'pi_1');
        $payment->update(['checkout_expires_at' => now()->addMinute()]);

        $this->artisan('payments:expire-checkouts')->assertSuccessful();

        $this->assertSame('active', $payment->fresh()->checkout_status);

        Http::assertNothingSent();
    }

    public function test_reopening_the_checkout_gives_more_time(): void
    {
        $payment = $this->abandoned('razorpay', 'order_1');
        $payment->update(['checkout_status' => 'expired', 'abandoned_at' => now()]);

        $this->actingAs($payment->user, 'api')
            ->getJson("/api/v1/payments/{$payment->id}/checkout")
            ->assertOk()
            ->assertJsonPath('data.payment.checkout_status', 'active');

        $payment->refresh();

        $this->assertTrue($payment->checkout_expires_at->isAfter(now()->addMinutes(29)));
        $this->assertNull($payment->abandoned_at);
    }

    public function test_sync_can_be_limited_to_recent_payments(): void
    {
        $old = $this->abandoned('stripe', 'pi_old');
        $old->forceFill(['created_at' => now()->subHours(25)])->save();

        $recent = $this->abandoned('stripe', 'pi_1');

        Http::fake(['*/payment_intents/pi_1' => Http::response($this->intent('succeeded'))]);

        $this->artisan('payments:sync', ['--hours' => '24'])->assertSuccessful();

        $this->assertSame('succeeded', $recent->fresh()->status);
        $this->assertSame('pending', $old->fresh()->status);
    }

    public function test_both_commands_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

        $this->assertStringContainsString('payments:sync --hours=24', $commands);
        $this->assertStringContainsString('payments:expire-checkouts', $commands);
    }

    private function abandoned(string $gateway, string $gatewayOrderId): Payment
    {
        return Payment::factory()->for(Order::factory())->create([
            'gateway' => $gateway,
            'gateway_order_id' => $gatewayOrderId,
            'checkout_status' => 'active',
            'checkout_expires_at' => now()->subMinute(),
        ]);
    }

    private function intent(string $status): array
    {
        return [
            'id' => 'pi_1',
            'status' => $status,
            'amount' => 49900,
            'amount_received' => $status === 'succeeded' ? 49900 : 0,
            'currency' => 'inr',
        ];
    }
}
