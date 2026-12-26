<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->actingAs($this->user, 'api');
    }

    public function test_payment_history_lists_only_own_payments_newest_first(): void
    {
        $order = Order::factory()->for($this->user)->create();
        $first = Payment::factory()->for($order)->create(['status' => 'cancelled']);
        $second = Payment::factory()->for($order)->create();
        Payment::factory()->create();

        $this->getJson('/api/v1/payments')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$second->id, $first->id])
            ->assertJsonPath('data.0.order_number', $order->order_number)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissingPath('data.0.gateway_client_secret');
    }

    public function test_invoices_exist_only_for_own_paid_orders(): void
    {
        $older = $this->buy(paidAt: '2026-01-10');
        $refunded = $this->buy(paidAt: '2026-02-10', status: 'refunded');
        $unpaid = Order::factory()->for($this->user)->create();
        Payment::factory()->for($unpaid)->create();
        $foreign = Payment::factory()->create(['status' => 'succeeded', 'paid_at' => now()])->order;

        $this->getJson('/api/v1/invoices')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$refunded->id, $older->id])
            ->assertJsonPath('data.0.status', 'refunded');

        $this->getJson("/api/v1/invoices/{$older->id}")
            ->assertOk()
            ->assertJsonPath('data.invoice_number', 'INV-'.substr($older->order_number, 3))
            ->assertJsonPath('data.customer.email', $this->user->email)
            ->assertJsonPath('data.items.0.product_name', 'Pro Plan')
            ->assertJsonPath('data.total_amount', 49900);

        $this->getJson("/api/v1/invoices/{$unpaid->id}")->assertNotFound();
        $this->getJson("/api/v1/invoices/{$foreign->id}")->assertNotFound();
    }

    public function test_paid_plan_is_an_active_subscription(): void
    {
        $this->travelTo('2026-02-10 12:00:00');

        $order = $this->buy(paidAt: '2026-01-31 12:00:00', quantity: 3);

        $this->getJson('/api/v1/subscriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.quantity', 3)
            ->assertJsonPath('data.0.last_order_id', $order->id)
            // One month after 31 January is the end of February.
            ->assertJsonPath('data.0.ends_at', '2026-02-28T12:00:00.000000Z')
            ->assertJsonPath('data.0.can_renew', true);

        $this->travelTo('2026-03-01');

        $this->getJson('/api/v1/subscriptions')
            ->assertJsonPath('data.0.status', 'expired');
    }

    public function test_early_renewal_extends_and_late_renewal_restarts(): void
    {
        $early = ProductPrice::factory()->create();
        $this->buy($early, '2026-01-01');
        $this->buy($early, '2026-01-20');

        $late = ProductPrice::factory()->create(['billing_interval' => 'yearly', 'interval_count' => 2]);
        $this->buy($late, '2020-01-01');
        $this->buy($late, '2026-01-15');

        $this->travelTo('2026-02-15');

        $this->getJson('/api/v1/subscriptions')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $late->id)
            ->assertJsonPath('data.0.started_at', '2026-01-15T00:00:00.000000Z')
            ->assertJsonPath('data.0.ends_at', '2028-01-15T00:00:00.000000Z')
            ->assertJsonPath('data.1.id', $early->id)
            ->assertJsonPath('data.1.started_at', '2026-01-01T00:00:00.000000Z')
            ->assertJsonPath('data.1.ends_at', '2026-03-01T00:00:00.000000Z');
    }

    public function test_unpaid_refunded_one_time_and_foreign_plans_are_not_subscriptions(): void
    {
        $this->buy(paidAt: '2026-01-01', status: 'refunded');
        $this->buy(paidAt: null, status: 'pending');
        $this->buy(ProductPrice::factory()->create(['billing_interval' => 'one_time']), '2026-01-01');
        $this->buy(paidAt: '2026-01-01', user: User::factory()->create());

        $this->getJson('/api/v1/subscriptions')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_withdrawn_price_cannot_be_renewed(): void
    {
        $price = ProductPrice::factory()->create();
        $this->buy($price, now()->toDateTimeString());
        $price->update(['is_active' => false]);

        $this->getJson('/api/v1/subscriptions')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.can_renew', false);
    }

    public function test_billing_pages_need_login(): void
    {
        auth('api')->forgetUser();

        foreach (['payments', 'invoices', 'subscriptions'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertUnauthorized();
        }
    }

    private function buy(
        ?ProductPrice $price = null,
        ?string $paidAt = null,
        string $status = 'succeeded',
        int $quantity = 1,
        ?User $user = null
    ): Order {
        $price ??= ProductPrice::factory()->create();

        $order = Order::factory()->for($user ?? $this->user)->create();

        $order->items()->create([
            'product_price_id' => $price->id,
            'product_name' => 'Pro Plan',
            'unit_amount' => $price->amount,
            'quantity' => $quantity,
            'total_amount' => $price->amount * $quantity,
            'currency' => 'INR',
        ]);

        Payment::factory()->for($order)->create(['status' => $status, 'paid_at' => $paidAt]);

        return $order;
    }
}
