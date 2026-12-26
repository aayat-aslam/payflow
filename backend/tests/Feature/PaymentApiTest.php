<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentApiTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Order $order;

    private ProductPrice $price;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::factory()->create();

        $product = Product::create([
            'name' => 'Premium Plan',
            'slug' => 'premium-plan',
            'description' => 'Premium subscription',
            'is_active' => true,
        ]);

        $this->price = ProductPrice::create([
            'product_id' => $product->id,
            'amount' => 49900,
            'currency' => 'INR',
            'billing_interval' => 'monthly',
            'interval_count' => 1,
            'is_active' => true,
        ]);

        $this->order = Order::create([
            'user_id' => $this->customer->id,
            'order_number' => 'PF-ORDER-'.uniqid(),
            'status' => 'pending_payment',
            'subtotal_amount' => 49900,
            'tax_amount' => 0,
            'total_amount' => 49900,
            'currency' => 'INR',
        ]);

        $this->order->items()->create([
            'product_price_id' => $this->price->id,
            'product_name' => 'Premium Plan',
            'unit_amount' => 49900,
            'quantity' => 1,
            'total_amount' => 49900,
            'currency' => 'INR',
        ]);

        $this->actingAs($this->customer, 'api');
    }

    private function fakeRazorpay(): void
    {
        config([
            'payments.gateways.razorpay.key_id' => 'rzp_test_key',
            'payments.gateways.razorpay.key_secret' => 'rzp_test_secret',
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
        ]);

        Http::fake([
            'api.razorpay.com/*' => Http::response([
                'id' => 'order_test_'.uniqid(),
                'entity' => 'order',
                'amount' => 49900,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
        ]);
    }

    private function fakeStripe(): void
    {
        config([
            'payments.gateways.stripe.secret_key' => 'sk_test_key',
            'payments.gateways.stripe.publishable_key' => 'pk_test_key',
            'payments.gateways.stripe.api_url' => 'https://api.stripe.com/v1',
        ]);

        Http::fake([
            'api.stripe.com/*' => Http::response([
                'id' => 'pi_test_'.uniqid(),
                'client_secret' => 'pi_secret_test',
                'status' => 'requires_payment_method',
                'amount' => 49900,
                'currency' => 'inr',
            ], 200),
        ]);
    }

    public function test_customer_can_create_razorpay_payment(): void
    {
        $this->fakeRazorpay();

        $response = $this->withHeader(
            'Idempotency-Key',
            'payment-test-001'
        )->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'razorpay',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath(
                'data.payment.gateway',
                'razorpay'
            )
            ->assertJsonPath(
                'data.payment.amount',
                49900
            )
            ->assertJsonPath(
                'data.payment.currency',
                'INR'
            )
            ->assertJsonPath(
                'data.payment.status',
                'pending'
            )
            ->assertJsonPath(
                'data.checkout.public_key',
                'rzp_test_key'
            )
            ->assertJsonPath(
                'meta.idempotent_replay',
                false
            );

        $this->assertDatabaseHas('payments', [
            'order_id' => $this->order->id,
            'user_id' => $this->customer->id,
            'gateway' => 'razorpay',
            'amount' => 49900,
            'status' => 'pending',
        ]);
    }

    public function test_customer_can_create_stripe_payment(): void
    {
        $this->fakeStripe();

        $response = $this->withHeader(
            'Idempotency-Key',
            'stripe-payment-001'
        )->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'stripe',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath(
                'data.payment.gateway',
                'stripe'
            )
            ->assertJsonPath(
                'data.checkout.client_secret',
                'pi_secret_test'
            )
            ->assertJsonPath(
                'data.checkout.public_key',
                'pk_test_key'
            );
    }

    public function test_same_idempotency_key_returns_existing_payment(): void
    {
        $this->fakeRazorpay();

        $headers = [
            'Idempotency-Key' => 'duplicate-payment-001',
        ];

        $first = $this->withHeaders($headers)->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'razorpay',
            ]
        );

        $first->assertCreated();

        $paymentId = $first->json('data.payment.id');

        $second = $this->withHeaders($headers)->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'razorpay',
            ]
        );

        $second->assertOk()
            ->assertJsonPath(
                'data.payment.id',
                $paymentId
            )
            ->assertJsonPath(
                'meta.idempotent_replay',
                true
            );

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_same_key_cannot_be_used_for_another_order(): void
    {
        $this->fakeRazorpay();

        $headers = [
            'Idempotency-Key' => 'same-key-001',
        ];

        $this->withHeaders($headers)->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            ['gateway' => 'razorpay']
        )->assertCreated();

        $anotherOrder = $this->createAnotherOrder();

        $this->withHeaders($headers)->postJson(
            "/api/v1/orders/{$anotherOrder->id}/payments",
            ['gateway' => 'razorpay']
        )->assertStatus(409);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_customer_cannot_pay_for_another_users_order(): void
    {
        $anotherUser = User::factory()->create();

        $anotherOrder = $this->createAnotherOrder($anotherUser);

        $this->withHeader(
            'Idempotency-Key',
            'unauthorized-payment-001'
        )->postJson(
            "/api/v1/orders/{$anotherOrder->id}/payments",
            ['gateway' => 'razorpay']
        )->assertNotFound();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_customer_cannot_create_second_active_payment(): void
    {
        $this->fakeRazorpay();

        $this->withHeader(
            'Idempotency-Key',
            'first-payment-001'
        )->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            ['gateway' => 'razorpay']
        )->assertCreated();

        $this->withHeader(
            'Idempotency-Key',
            'second-payment-001'
        )->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            ['gateway' => 'razorpay']
        )->assertStatus(409);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_frontend_cannot_override_payment_amount(): void
    {
        $this->fakeRazorpay();

        $response = $this->withHeader(
            'Idempotency-Key',
            'amount-tampering-001'
        )->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'razorpay',
                'amount' => 1,
                'currency' => 'USD',
            ]
        );

        $response->assertCreated()
            ->assertJsonPath(
                'data.payment.amount',
                49900
            )
            ->assertJsonPath(
                'data.payment.currency',
                'INR'
            );
    }

    public function test_idempotency_key_is_required(): void
    {
        $this->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            [
                'gateway' => 'razorpay',
            ]
        )->assertUnprocessable();
    }

    public function test_customer_can_resume_an_unfinished_payment(): void
    {
        $this->fakeStripe();

        $paymentId = $this->withHeader('Idempotency-Key', 'resume-001')
            ->postJson("/api/v1/orders/{$this->order->id}/payments", ['gateway' => 'stripe'])
            ->json('data.payment.id');

        $this->getJson("/api/v1/payments/{$paymentId}/checkout")
            ->assertOk()
            ->assertJsonPath('data.payment.id', $paymentId)
            ->assertJsonPath('data.checkout.client_secret', 'pi_secret_test');

        Payment::findOrFail($paymentId)->update(['status' => 'succeeded']);

        $this->getJson("/api/v1/payments/{$paymentId}/checkout")
            ->assertStatus(409)
            ->assertJsonMissingPath('data');
    }

    public function test_customer_cannot_resume_another_users_payment(): void
    {
        $anotherOrder = $this->createAnotherOrder(User::factory()->create());

        $payment = Payment::create([
            'order_id' => $anotherOrder->id,
            'user_id' => $anotherOrder->user_id,
            'payment_reference' => 'PF-OTHER-001',
            'gateway' => 'stripe',
            'gateway_client_secret' => 'private-secret',
            'idempotency_key' => 'other-001',
            'amount' => 49900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $this->getJson("/api/v1/payments/{$payment->id}/checkout")
            ->assertNotFound();
    }

    public function test_customer_can_retrieve_payment(): void
    {
        $payment = Payment::create([
            'order_id' => $this->order->id,
            'user_id' => $this->customer->id,
            'payment_reference' => 'PF-RETRIEVE-001',
            'gateway' => 'razorpay',
            'idempotency_key' => 'retrieve-001',
            'amount' => 49900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $this->getJson(
            "/api/v1/payments/{$payment->id}"
        )
            ->assertOk()
            ->assertJsonPath(
                'data.id',
                $payment->id
            );
    }

    public function test_customer_cannot_retrieve_another_users_payment(): void
    {
        $anotherUser = User::factory()->create();

        $anotherOrder = $this->createAnotherOrder($anotherUser);

        $payment = Payment::create([
            'order_id' => $anotherOrder->id,
            'user_id' => $anotherUser->id,
            'payment_reference' => 'PF-PRIVATE-001',
            'gateway' => 'razorpay',
            'idempotency_key' => 'private-001',
            'amount' => 49900,
            'currency' => 'INR',
            'status' => 'pending',
        ]);

        $this->getJson(
            "/api/v1/payments/{$payment->id}"
        )->assertNotFound();
    }

    public function test_rejected_payment_is_failed_and_can_be_retried(): void
    {
        $this->configureRazorpay();

        Http::fakeSequence('api.razorpay.com/*')
            ->push(['error' => ['description' => 'Secret detail']], 400)
            ->push(['id' => 'order_test_retry'], 200);

        $this->pay('rejected-001')
            ->assertStatus(502)
            ->assertJsonPath('code', 'PAYMENT_NOT_CREATED')
            ->assertJsonPath('retryable', true)
            ->assertDontSee('Secret detail');

        $this->assertDatabaseHas('payments', [
            'idempotency_key' => 'rejected-001',
            'status' => 'failed',
        ]);

        $this->pay('rejected-002')->assertCreated();
    }

    public function test_missing_credentials_do_not_lock_the_order(): void
    {
        config(['payments.gateways.razorpay.key_id' => null]);
        Http::fake();

        $this->pay('no-credentials-001')->assertStatus(502);

        Http::assertNothingSent();
        $this->assertDatabaseHas('payments', ['status' => 'failed']);
    }

    public function test_unknown_result_keeps_the_order_locked(): void
    {
        $this->configureRazorpay();

        Http::fake(['api.razorpay.com/*' => Http::failedConnection()]);

        $this->pay('timeout-001')
            ->assertStatus(502)
            ->assertJsonPath('reconciliation_required', true);

        $this->assertDatabaseHas('payments', ['status' => 'initiated']);

        $this->pay('timeout-002')->assertStatus(409);
    }

    public function test_provider_server_error_keeps_the_order_locked(): void
    {
        $this->configureRazorpay();

        Http::fake(['api.razorpay.com/*' => Http::response([], 500)]);

        $this->pay('server-error-001')
            ->assertStatus(502)
            ->assertJsonPath('reconciliation_required', true);

        $this->assertDatabaseHas('payments', ['status' => 'initiated']);
    }

    public function test_non_numeric_ids_return_not_found(): void
    {
        $this->getJson('/api/v1/payments/abc')->assertNotFound();
        $this->getJson('/api/v1/orders/abc/payments')->assertNotFound();
        $this->postJson('/api/v1/orders/abc/payments')->assertNotFound();
    }

    private function configureRazorpay(): void
    {
        config([
            'payments.gateways.razorpay.key_id' => 'rzp_test_key',
            'payments.gateways.razorpay.key_secret' => 'rzp_test_secret',
            'payments.gateways.razorpay.api_url' => 'https://api.razorpay.com/v1',
        ]);
    }

    private function pay(string $idempotencyKey): TestResponse
    {
        return $this->postJson(
            "/api/v1/orders/{$this->order->id}/payments",
            ['gateway' => 'razorpay'],
            ['Idempotency-Key' => $idempotencyKey]
        );
    }

    private function createAnotherOrder(?User $user = null): Order
    {
        $user ??= $this->customer;

        return Order::create([
            'user_id' => $user->id,
            'order_number' => 'PF-ORDER-'.uniqid(),
            'status' => 'pending_payment',
            'subtotal_amount' => 49900,
            'tax_amount' => 0,
            'total_amount' => 49900,
            'currency' => 'INR',
        ]);
    }
}
