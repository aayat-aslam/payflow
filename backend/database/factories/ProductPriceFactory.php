<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductPrice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductPrice>
 */
class ProductPriceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => fn () => Product::create([
                'name' => 'Pro Plan',
                'slug' => 'plan-'.Str::lower(Str::random(10)),
                'is_active' => true,
            ])->id,
            'amount' => 49900,
            'currency' => 'INR',
            'billing_interval' => 'monthly',
            'interval_count' => 1,
            'is_active' => true,
        ];
    }
}
