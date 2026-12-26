<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'order_number' => 'PF-'.Str::upper(Str::random(12)),
            'status' => 'pending_payment',
            'subtotal_amount' => 49900,
            'tax_amount' => 0,
            'total_amount' => 49900,
            'currency' => 'INR',
        ];
    }
}
