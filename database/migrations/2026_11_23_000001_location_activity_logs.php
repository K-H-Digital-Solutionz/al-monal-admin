<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('rider_location_logs')) {
            Schema::create('rider_location_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->constrained()->cascadeOnDelete();
                $table->decimal('lat', 12, 8);
                $table->decimal('lng', 12, 8);
                $table->string('source', 40)->nullable(); // app_pulse, login, order_action
                $table->timestamp('logged_at');
                $table->timestamps();
                $table->index(['rider_id', 'logged_at']);
            });
        }

        if (!Schema::hasTable('rider_activity_logs')) {
            Schema::create('rider_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
                $table->string('action', 80); // status_active, status_inactive, accept, cancel, location, login, complete...
                $table->string('title')->nullable();
                $table->text('details')->nullable();
                $table->timestamp('logged_at');
                $table->timestamps();
                $table->index(['rider_id', 'logged_at']);
                $table->index(['order_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_activity_logs');
        Schema::dropIfExists('rider_location_logs');
    }
};
