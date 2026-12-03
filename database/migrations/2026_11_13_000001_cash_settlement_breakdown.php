<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_settlements', function (Blueprint $table) {
            if (!Schema::hasColumn('cash_settlements', 'cod_orders_count')) {
                $table->unsignedInteger('cod_orders_count')->default(0)->after('items_count');
            }
            if (!Schema::hasColumn('cash_settlements', 'cod_items_count')) {
                $table->unsignedInteger('cod_items_count')->default(0)->after('cod_orders_count');
            }
            if (!Schema::hasColumn('cash_settlements', 'clear_orders_count')) {
                $table->unsignedInteger('clear_orders_count')->default(0)->after('cod_items_count');
            }
            if (!Schema::hasColumn('cash_settlements', 'clear_items_count')) {
                $table->unsignedInteger('clear_items_count')->default(0)->after('clear_orders_count');
            }
            if (!Schema::hasColumn('cash_settlements', 'clear_order_ids')) {
                $table->json('clear_order_ids')->nullable()->after('order_ids');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'permissions')) {
                $table->json('permissions')->nullable()->after('role');
            }
            if (!Schema::hasColumn('users', 'is_super_admin')) {
                $table->boolean('is_super_admin')->default(false)->after('role');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cash_settlements', function (Blueprint $table) {
            $cols = ['cod_orders_count','cod_items_count','clear_orders_count','clear_items_count','clear_order_ids'];
            foreach ($cols as $c) {
                if (Schema::hasColumn('cash_settlements', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'permissions')) {
                $table->dropColumn('permissions');
            }
            if (Schema::hasColumn('users', 'is_super_admin')) {
                $table->dropColumn('is_super_admin');
            }
        });
    }
};
