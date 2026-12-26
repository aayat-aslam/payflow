<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'user_id' => fn (array $attributes) => Order::findOrFail($attributes['order_id'])->user_id,
            'payment_reference' => 'PF-'.Str::upper((string) Str::uuid()),
            'gateway' => 'razorpay',
            'idempotency_key' => (string) Str::uuid(),
            'amount' => 49900,
            'currency' => 'INR',
            'status' => Payment::STATUS_PENDING,
        ];
    }
}
