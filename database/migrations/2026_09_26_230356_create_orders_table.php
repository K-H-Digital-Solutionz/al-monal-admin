<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();

            // Customer details
            $table->string('customer_name');
            $table->string('customer_phone');
            $table->text('customer_notes')->nullable();

            // Pickup location
            $table->string('pickup_address');
            $table->decimal('pickup_lat', 10, 7)->nullable();
            $table->decimal('pickup_lng', 10, 7)->nullable();

            // Destination / Delivery location
            $table->string('destination_address');
            $table->decimal('destination_lat', 10, 7)->nullable();
            $table->decimal('destination_lng', 10, 7)->nullable();

            // Status workflow (exact as scope)
            $table->enum('status', [
                'ORDER_CREATED',
                'RIDER_ASSIGNED',
                'PICKUP',
                'IN_TRANSIT',
                'DELIVERY',
                'COMPLETED'
            ])->default('ORDER_CREATED');

            // Relations
            $table->foreignId('assigned_rider_id')->nullable()->constrained('riders')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete(); // Admin who created

            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
