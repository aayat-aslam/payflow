<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('order_id')
                ->constrained()
                ->restrictOnDelete();

            $table->foreignId('user_id')
                ->constrained()
                ->restrictOnDelete();

            $table->string('payment_reference', 50)->unique();

            $table->string('gateway', 30);

            $table->string('gateway_order_id', 191)->nullable();
            $table->string('gateway_payment_id', 191)->nullable();

            $table->string('idempotency_key', 100);

            // All monetary amounts are stored in minor units.
            // Example: INR 499.00 = 49900 paise.
            $table->unsignedBigInteger('amount');

            $table->char('currency', 3);

            $table->string('status', 30)->default('initiated');

            $table->string('payment_method', 50)->nullable();

            $table->string('failure_code', 100)->nullable();
            $table->text('failure_message')->nullable();

            $table->json('gateway_response')->nullable();

            $table->timestamp('initiated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();

            // Prevent duplicate payment creation for the same
            // customer and idempotency key.
            $table->unique(
                ['user_id', 'idempotency_key'],
                'payments_user_idempotency_unique'
            );

            // A gateway payment ID must not be associated
            // with multiple payment records.
            $table->unique(
                ['gateway', 'gateway_payment_id'],
                'payments_gateway_payment_unique'
            );

            $table->index(['order_id', 'status']);
            $table->index(['gateway', 'gateway_order_id']);
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();

            $table->string('gateway', 30);

            $table->string('event_id', 191);

            $table->string('event_type', 100);

            $table->json('payload');

            $table->timestamp('signature_verified_at')->nullable();

            $table->string('status', 30)->default('received');

            $table->text('processing_error')->nullable();

            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();

            $table->timestamps();

            // Prevent processing the same gateway event twice.
            $table->unique(
                ['gateway', 'event_id'],
                'webhook_gateway_event_unique'
            );

            $table->index(['gateway', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payments');
    }
};
