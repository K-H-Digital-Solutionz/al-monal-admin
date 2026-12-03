<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('payment_type')->default('cod')->after('customer_notes'); // cod | clear
            $table->string('currency', 8)->default('SAR')->after('payment_type');
            $table->decimal('subtotal', 12, 2)->default(0)->after('currency');
            $table->decimal('shipping', 12, 2)->default(0)->after('subtotal');
            $table->decimal('total', 12, 2)->default(0)->after('shipping');
            $table->boolean('cod_collected')->default(false)->after('total');
            $table->timestamp('cod_collected_at')->nullable()->after('cod_collected');
            $table->unsignedBigInteger('cod_collected_by')->nullable()->after('cod_collected_at');
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('unit_price', 12, 2);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('line_total', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'payment_type', 'currency', 'subtotal', 'shipping', 'total',
                'cod_collected', 'cod_collected_at', 'cod_collected_by',
            ]);
        });
    }
};
