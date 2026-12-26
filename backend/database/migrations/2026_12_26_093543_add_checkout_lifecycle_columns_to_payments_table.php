<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('checkout_status', 20)
                ->default('active')
                ->index();

            $table->timestamp('checkout_expires_at')
                ->nullable()
                ->index();

            $table->timestamp('abandoned_at')
                ->nullable();

            $table->timestamp('gateway_checked_at')
                ->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['checkout_status']);
            $table->dropIndex(['checkout_expires_at']);

            $table->dropColumn([
                'checkout_status',
                'checkout_expires_at',
                'abandoned_at',
                'gateway_checked_at',
            ]);
        });
    }
};
