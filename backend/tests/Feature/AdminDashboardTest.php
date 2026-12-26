<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductPrice;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->admin->forceFill(['is_admin' => true])->save();
        $this->actingAs($this->admin, 'api');
    }

    #[DataProvider('adminRoutes')]
    public function test_customers_and_guests_cannot_use_admin_endpoints(string $method, string $path): void
    {
        $this->actingAs(User::factory()->create(), 'api')
            ->json($method, "/api/v1/admin/{$path}")
            ->assertForbidden();

        $this->app['auth']->forgetGuards();

        $this->json($method, "/api/v1/admin/{$path}")->assertUnauthorized();
    }

    public static function adminRoutes(): array
    {
        return array_map(fn (string $route) => explode(' ', $route), [
            'GET analytics',
            'GET payments',
            'GET payments/1',
            'POST payments/1/sync',
            'POST payments/1/refunds',
            'GET refunds',
            'GET invoices',
            'GET invoices/1',
            'GET subscriptions',
            'GET customers',
            'GET customers/1',
            'POST customers/1/block',
            'DELETE customers/1/block',
        ]);
    }

    public function test_revenue_is_reported_per_currency_and_day(): void
    {
        $this->travelTo('2026-03-10 06:00:00');

        // 20:00 UTC on 8 March is already 9 March in India.
        $payment = $this->buy('2026-03-08 20:00:00');
        $this->buy('2026-03-10 05:00:00', gateway: 'stripe');
        $this->buy('2026-03-09 05:00:00', currency: 'USD');
        // The seven days before.
        $this->buy('2026-03-01 05:00:00');
        // Not paid.
        Payment::factory()->create();

        Refund::factory()->for($payment)->create(['status' => 'succeeded', 'processed_at' => '2026-03-10 01:00:00']);
        Refund::factory()->for($payment)->create();

        $response = $this->getJson('/api/v1/admin/analytics?range=7d&timezone=Asia/Calcutta')->assertOk();

        $response
            ->assertJsonPath('data.currencies.*.currency', ['INR', 'USD'])
            ->assertJsonPath('data.currencies.0.received', 99800)
            ->assertJsonPath('data.currencies.0.refunded', 10000)
            ->assertJsonPath('data.currencies.0.net', 89800)
            ->assertJsonPath('data.currencies.0.previous_net', 49900)
            ->assertJsonPath('data.currencies.0.payments_count', 2)
            ->assertJsonPath('data.currencies.0.products', [['name' => 'Pro Plan', 'amount' => 99800]])
            ->assertJsonCount(2, 'data.currencies.0.gateways')
            ->assertJsonPath('data.currencies.1.received', 49900)
            ->assertJsonPath('data.pending_refunds_count', 1);

        $series = collect($response->json('data.currencies.0.series'))->keyBy('date');

        $this->assertSame('2026-03-04', $series->keys()->first());
        $this->assertCount(7, $series);
        $this->assertSame(0, $series['2026-03-08']['received']);
        $this->assertSame(49900, $series['2026-03-09']['received']);
        $this->assertSame(['date' => '2026-03-10', 'received' => 49900, 'refunded' => 10000], $series['2026-03-10']);
    }

    #[DataProvider('ranges')]
    public function test_longer_ranges_use_whole_weeks_and_months(string $range, int $steps, string $first): void
    {
        $this->travelTo('2026-03-31 12:00:00');
        $this->buy($first.' 00:00:00');

        $this->getJson("/api/v1/admin/analytics?range={$range}")
            ->assertOk()
            ->assertJsonCount($steps, 'data.currencies.0.series')
            ->assertJsonPath('data.currencies.0.series.0', ['date' => $first, 'received' => 49900, 'refunded' => 0]);
    }

    public static function ranges(): array
    {
        return [['30d', 30, '2026-03-02'], ['13w', 13, '2026-01-05'], ['12m', 12, '2025-04-01']];
    }

    public function test_payments_can_be_searched_and_filtered(): void
    {
        $paid = $this->buy('2026-01-01', gateway: 'stripe');
        $open = Payment::factory()->create();

        $this->getJson('/api/v1/admin/payments')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$open->id, $paid->id])
            ->assertJsonPath('data.1.customer.email', $paid->user->email)
            ->assertJsonMissingPath('data.0.gateway_client_secret');

        foreach ([
            'status=open' => $open,
            'status=succeeded' => $paid,
            'gateway=stripe' => $paid,
            'search='.urlencode($open->user->email) => $open,
            'search='.strtolower($paid->order->order_number) => $paid,
            'search='.$paid->payment_reference => $paid,
        ] as $query => $expected) {
            $this->getJson("/api/v1/admin/payments?{$query}")->assertJsonPath('data.*.id', [$expected->id]);
        }

        // "%" is searched for as text.
        $this->getJson('/api/v1/admin/payments?search=%25')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/payments?status=nope')->assertUnprocessable();
    }

    public function test_payment_details_include_refunds(): void
    {
        $payment = $this->buy('2026-01-01');
        Refund::factory()->for($payment)->create(['created_by' => $this->admin->id, 'reason' => 'Duplicate']);

        $this->getJson("/api/v1/admin/payments/{$payment->id}")
            ->assertOk()
            ->assertJsonPath('data.refundable_amount', 39900)
            ->assertJsonPath('data.refunds.0.reason', 'Duplicate')
            ->assertJsonPath('data.refunds.0.created_by', $this->admin->name);

        $this->getJson('/api/v1/admin/refunds?status=pending&search='.$payment->order->order_number)
            ->assertOk()
            ->assertJsonPath('data.0.payment.order_number', $payment->order->order_number)
            ->assertJsonPath('data.0.payment.customer.email', $payment->user->email);
    }

    public function test_invoices_of_all_customers_can_be_found_by_number(): void
    {
        $payment = $this->buy('2026-01-01');
        $other = $this->buy('2026-01-02');
        Order::factory()->create();

        $this->getJson('/api/v1/admin/invoices')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$other->order_id, $payment->order_id])
            ->assertJsonPath('data.1.customer.email', $payment->user->email);

        $number = str_replace('PF-', 'inv-', $payment->order->order_number);

        $this->getJson("/api/v1/admin/invoices?search={$number}")
            ->assertJsonPath('data.*.id', [$payment->order_id]);

        $this->getJson("/api/v1/admin/invoices/{$payment->order_id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.product_name', 'Pro Plan');
    }

    public function test_subscriptions_of_all_customers_are_listed_separately(): void
    {
        $this->travelTo('2026-03-10');

        $price = ProductPrice::factory()->create();
        $active = $this->buy('2026-03-01', price: $price);
        $expired = $this->buy('2026-01-01', price: $price);

        $this->getJson('/api/v1/admin/subscriptions')
            ->assertOk()
            ->assertJsonPath('data.*.id', ["{$active->user_id}-{$price->id}", "{$expired->user_id}-{$price->id}"])
            ->assertJsonPath('data.*.status', ['active', 'expired'])
            ->assertJsonPath('data.0.last_payment_id', $active->id)
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/admin/subscriptions?status=expired')
            ->assertJsonPath('data.*.customer.id', [$expired->user_id]);
        $this->getJson('/api/v1/admin/subscriptions?search='.urlencode($active->user->email))
            ->assertJsonPath('data.*.customer.id', [$active->user_id]);
    }

    public function test_customers_show_what_they_spent_after_refunds(): void
    {
        $payment = $this->buy('2026-01-01');
        $payment->update(['status' => 'partially_refunded', 'refunded_amount' => 10000]);
        Payment::factory()->for($payment->order)->create(['status' => 'cancelled']);

        $this->getJson('/api/v1/admin/customers')
            ->assertOk()
            ->assertJsonPath('data.*.id', [$payment->user_id])
            ->assertJsonPath('data.0.orders_count', 1)
            ->assertJsonPath('data.0.spent', [['currency' => 'INR', 'amount' => 39900]]);

        $this->getJson("/api/v1/admin/customers/{$payment->user_id}")
            ->assertOk()
            ->assertJsonPath('data.customer.email', $payment->user->email)
            ->assertJsonCount(1, 'data.subscriptions')
            ->assertJsonCount(2, 'data.payments');
    }

    public function test_blocked_customer_is_signed_out_until_unblocked(): void
    {
        $customer = User::factory()->create(['password' => 'secret-pass']);
        $login = ['email' => $customer->email, 'password' => 'secret-pass'];
        $token = $this->postJson('/api/v1/auth/login', $login)->assertOk()->json('data.access_token');

        $this->actingAs($this->admin, 'api')
            ->postJson("/api/v1/admin/customers/{$customer->id}/block")
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/orders')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', $login)->assertForbidden();
        // A wrong password doesn't reveal that the account is blocked.
        $this->postJson('/api/v1/auth/login', ['password' => 'wrong'] + $login)->assertUnauthorized();

        $this->actingAs($this->admin, 'api')
            ->deleteJson("/api/v1/admin/customers/{$customer->id}/block")
            ->assertOk()
            ->assertJsonPath('data.blocked_at', null);

        $this->postJson('/api/v1/auth/login', $login)->assertOk();
    }

    public function test_administrators_cannot_be_blocked(): void
    {
        $this->postJson("/api/v1/admin/customers/{$this->admin->id}/block")->assertConflict();

        $this->assertNull($this->admin->fresh()->blocked_at);
    }

    private function buy(
        string $paidAt,
        string $gateway = 'razorpay',
        string $currency = 'INR',
        ?ProductPrice $price = null
    ): Payment {
        $order = Order::factory()->create(['status' => 'completed', 'currency' => $currency]);

        $order->items()->create([
            'product_price_id' => ($price ?? ProductPrice::factory()->create())->id,
            'product_name' => 'Pro Plan',
            'unit_amount' => 49900,
            'quantity' => 1,
            'total_amount' => 49900,
            'currency' => $currency,
        ]);

        return Payment::factory()->for($order)->create([
            'status' => 'succeeded',
            'gateway' => $gateway,
            'currency' => $currency,
            'paid_at' => $paidAt,
        ]);
    }
}
