<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riders', function (Blueprint $table) {
            if (!Schema::hasColumn('riders', 'location_updated_at')) {
                $table->timestamp('location_updated_at')->nullable()->after('last_lng');
            }
            if (!Schema::hasColumn('riders', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->after('status');
            }
            if (!Schema::hasColumn('riders', 'duty_started_at')) {
                $table->timestamp('duty_started_at')->nullable()->after('status_changed_at');
            }
            if (!Schema::hasColumn('riders', 'last_active_at')) {
                $table->timestamp('last_active_at')->nullable()->after('duty_started_at');
            }
        });

        if (!Schema::hasTable('rider_status_logs')) {
            Schema::create('rider_status_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('rider_id')->constrained()->cascadeOnDelete();
                $table->string('status', 20); // active / inactive
                $table->timestamp('changed_at');
                $table->timestamps();
                $table->index(['rider_id', 'changed_at']);
            });
        }

        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'dedupe_key')) {
                $table->string('dedupe_key', 64)->nullable()->index()->after('id');
            }
            if (!Schema::hasColumn('orders', 'cancel_reason')) {
                $table->string('cancel_reason', 500)->nullable()->after('customer_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_status_logs');
        Schema::table('riders', function (Blueprint $table) {
            foreach (['location_updated_at', 'status_changed_at', 'duty_started_at', 'last_active_at'] as $c) {
                if (Schema::hasColumn('riders', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('orders', function (Blueprint $table) {
            foreach (['dedupe_key', 'cancel_reason'] as $c) {
                if (Schema::hasColumn('orders', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
