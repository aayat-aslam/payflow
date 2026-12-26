<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();

            $table->foreignId('payment_id')
                ->constrained()
                ->restrictOnDelete();

            // Empty when the refund was made in the provider's dashboard.
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();

            $table->string('refund_reference', 50)->unique();
            $table->string('gateway_refund_id', 191)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();

            // Minor currency units, like payments.
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);

            // pending, succeeded, failed
            $table->string('status', 20)->default('pending');

            $table->string('reason', 500)->nullable();
            $table->text('failure_message')->nullable();

            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // A payment belongs to one provider, so this is unique enough.
            $table->unique(['payment_id', 'gateway_refund_id']);
            $table->index(['status', 'processed_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('refunded_amount')->default(0);

            $table->index('paid_at');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['paid_at']);
            $table->dropColumn('refunded_amount');
        });

        Schema::dropIfExists('refunds');
    }
};
