<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('city_rider', function (Blueprint $table) {
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rider_id')->constrained()->cascadeOnDelete();
            $table->primary(['rider_id', 'city_id']);
        });

        Schema::create('order_creation_lock', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
        });
        DB::table('order_creation_lock')->insert(['id' => 1]);

        Schema::table('order_status_histories', function (Blueprint $table) {
            $table->string('status', 24)->change();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_creation_lock');
        Schema::dropIfExists('city_rider');
        // Keep the status column able to store existing cancellation history.
    }
};
