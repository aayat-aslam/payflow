<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image_url')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();

            $table->foreignId('product_id')
                ->constrained()
                ->restrictOnDelete();

            // Amount in minor currency units: 49900 = INR 499.00
            $table->unsignedBigInteger('amount');

            $table->char('currency', 3)->default('INR');

            // one_time, monthly, yearly
            $table->string('billing_interval')->default('one_time');

            $table->unsignedSmallInteger('interval_count')->default(1);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['product_id', 'is_active']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('order_number')->unique();

            // Prevent duplicate order creation on client retries.
            $table->string('idempotency_key', 100)->nullable();

            // pending_payment, processing, completed, cancelled, failed
            $table->string('status')->default('pending_payment');

            $table->unsignedBigInteger('subtotal_amount');
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total_amount');

            $table->char('currency', 3)->default('INR');

            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained()
                ->cascadeOnDelete();

            $table->foreignId('product_price_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            // Historical snapshots
            $table->string('product_name');
            $table->unsignedBigInteger('unit_amount');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('total_amount');

            $table->char('currency', 3)->default('INR');

            $table->timestamps();

            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('products');
    }
};
