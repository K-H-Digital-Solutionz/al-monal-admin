<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('cod_settled')->default(false)->after('cod_collected_by');
            $table->timestamp('cod_settled_at')->nullable()->after('cod_settled');
            $table->unsignedBigInteger('cod_settled_by')->nullable()->after('cod_settled_at');
            $table->string('payment_slip_path')->nullable()->after('cod_settled_by');
            $table->timestamp('payment_marked_online_at')->nullable()->after('payment_slip_path');
        });

        // Add CANCELLED to status enum (MySQL)
        try {
            DB::statement("ALTER TABLE orders MODIFY COLUMN status ENUM(
                'ORDER_CREATED',
                'RIDER_ASSIGNED',
                'PICKUP',
                'IN_TRANSIT',
                'DELIVERY',
                'COMPLETED',
                'CANCELLED'
            ) NOT NULL DEFAULT 'ORDER_CREATED'");
        } catch (\Throwable $e) {
            // SQLite / non-MySQL: ignore; app still accepts CANCELLED via string if column is string
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'cod_settled',
                'cod_settled_at',
                'cod_settled_by',
                'payment_slip_path',
                'payment_marked_online_at',
            ]);
        });
    }
};
