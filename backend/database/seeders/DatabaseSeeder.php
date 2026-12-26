<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sample accounts and products for local development. Safe to run repeatedly.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // These accounts use a well-known password.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Sample data can only be seeded locally.');
        }

        $this->seedUser('PayFlow Admin', 'admin@example.com', isAdmin: true);
        $this->seedUser('Test Customer', 'customer@example.com');

        $this->seedProduct('Starter Plan', 'starter-plan', 'For trying PayFlow on your own.', [
            ['amount' => 19900, 'billing_interval' => 'monthly'],
            ['amount' => 199900, 'billing_interval' => 'yearly'],
        ]);
        $this->seedProduct('Pro Plan', 'pro-plan', 'For small teams that bill customers every month.', [
            ['amount' => 49900, 'billing_interval' => 'monthly'],
            ['amount' => 499900, 'billing_interval' => 'yearly'],
        ]);
        $this->seedProduct('Business Plan', 'business-plan', 'For larger teams that need more control.', [
            ['amount' => 149900, 'billing_interval' => 'monthly'],
            ['amount' => 1499900, 'billing_interval' => 'yearly'],
        ]);
        $this->seedProduct('Onboarding Session', 'onboarding-session', 'A one-hour guided setup with our team.', [
            ['amount' => 99900, 'billing_interval' => 'one_time'],
        ]);
    }

    private function seedUser(string $name, string $email, bool $isAdmin = false): void
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'password'],
        );

        if ($user->wasRecentlyCreated) {
            $user->forceFill(['is_admin' => $isAdmin])->save();
        }
    }

    /**
     * @param  list<array{amount: int, billing_interval: string}>  $prices
     */
    private function seedProduct(string $name, string $slug, string $description, array $prices): void
    {
        $product = Product::firstOrCreate(
            ['slug' => $slug],
            ['name' => $name, 'description' => $description, 'is_active' => true],
        );

        if (! $product->wasRecentlyCreated) {
            return;
        }

        foreach ($prices as $price) {
            $product->prices()->create($price + ['currency' => 'INR']);
        }
    }
}
