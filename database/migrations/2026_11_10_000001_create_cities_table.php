<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('city_id')->nullable()->after('destination_lng')->constrained('cities')->nullOnDelete();
        });

        $names = [
            'Riyadh', 'Taif', 'Dammam', 'Madinah', 'Jeddah', 'Rabigh', 'Yanbu',
            'Al Ahsa (Hofuf)', 'Al Qassim', 'Majmaah', 'Shaqra', 'Jazan', 'Hail',
            'Tabuk', 'Makkah Jumam', 'Makkah', 'Makkah Alhada', 'Jubail', 'Baqiq',
            'Al Kharj', 'Khamis Mushait', 'Abha', 'Hafar Al Batin', 'Najran',
        ];
        $now = now();
        foreach ($names as $i => $name) {
            DB::table('cities')->insert([
                'name' => $name,
                'is_active' => true,
                'sort_order' => $i + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('city_id');
        });
        Schema::dropIfExists('cities');
    }
};
