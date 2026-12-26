<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Refund>
 */
class RefundFactory extends Factory
{
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'refund_reference' => 'RF-'.Str::upper((string) Str::uuid()),
            'amount' => 10000,
            'currency' => 'INR',
            'status' => Refund::STATUS_PENDING,
        ];
    }
}
