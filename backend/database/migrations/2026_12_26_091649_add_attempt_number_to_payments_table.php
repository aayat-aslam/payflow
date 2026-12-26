<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempt_number')
                ->default(1)
                ->after('id');

            $table->timestamp('retry_allowed_at')
                ->nullable()
                ->after('attempt_number');

            $table->index(
                ['order_id', 'attempt_number'],
                'payments_order_attempt_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_order_attempt_index');

            $table->dropColumn([
                'attempt_number',
                'retry_allowed_at',
            ]);
        });
    }
};
