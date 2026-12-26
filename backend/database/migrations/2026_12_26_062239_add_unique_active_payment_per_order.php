<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException(
                'This migration requires PostgreSQL.'
            );
        }

        DB::statement("
            CREATE UNIQUE INDEX payments_one_active_per_order
            ON payments (order_id)
            WHERE status IN ('initiated', 'pending')
        ");
    }

    public function down(): void
    {
        DB::statement(
            'DROP INDEX IF EXISTS payments_one_active_per_order'
        );
    }
};
