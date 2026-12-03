<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'items_quantity')) {
                $table->unsignedInteger('items_quantity')->default(0)->after('total');
            }
        });

        // Backfill from current order_items
        if (Schema::hasTable('order_items')) {
            DB::statement('
                UPDATE orders
                SET items_quantity = (
                    SELECT COALESCE(SUM(oi.quantity), 0)
                    FROM order_items oi
                    WHERE oi.order_id = orders.id
                )
            ');
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'items_quantity')) {
                $table->dropColumn('items_quantity');
            }
        });
    }
};
