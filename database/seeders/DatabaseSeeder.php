<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Rider;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // ============================================
        // 1. ADMIN USER
        // ============================================
        $admin = User::create([
            'name'     => 'Admin',
            'email'    => 'admin@delivery.com',
            'phone'    => '03001234567',
            'role'     => 'admin',
            'is_super_admin' => true,
            'password' => Hash::make('password'),
        ]);

        // ============================================
        // 2. SAMPLE RIDERS
        // ============================================

        // Rider 1 - Active
        $riderUser1 = User::create([
            'name'     => 'Ali Khan',
            'email'    => 'ali.rider@delivery.com',
            'phone'    => '03001112233',
            'role'     => 'rider',
            'password' => Hash::make('password'),
        ]);

        Rider::create([
            'user_id'        => $riderUser1->id,
            'vehicle_type'   => 'bike',
            'vehicle_number' => 'LES-1234',
            'status'         => 'active',
            'last_lat'       => 31.5204,
            'last_lng'       => 74.3587,
        ]);

        // Rider 2 - Active
        $riderUser2 = User::create([
            'name'     => 'Usman Ahmed',
            'email'    => 'usman.rider@delivery.com',
            'phone'    => '03004445566',
            'role'     => 'rider',
            'password' => Hash::make('password'),
        ]);

        Rider::create([
            'user_id'        => $riderUser2->id,
            'vehicle_type'   => 'bike',
            'vehicle_number' => 'LES-5678',
            'status'         => 'active',
            'last_lat'       => 31.5497,
            'last_lng'       => 74.3436,
        ]);

        // Rider 3 - Inactive
        $riderUser3 = User::create([
            'name'     => 'Bilal Hussain',
            'email'    => 'bilal.rider@delivery.com',
            'phone'    => '03007778899',
            'role'     => 'rider',
            'password' => Hash::make('password'),
        ]);

        Rider::create([
            'user_id'        => $riderUser3->id,
            'vehicle_type'   => 'car',
            'vehicle_number' => 'LES-9012',
            'status'         => 'inactive',
            'last_lat'       => null,
            'last_lng'       => null,
        ]);

        // Rider 4 - Active
        $riderUser4 = User::create([
            'name'     => 'Hamza Ali',
            'email'    => 'hamza.rider@delivery.com',
            'phone'    => '03009998877',
            'role'     => 'rider',
            'password' => Hash::make('password'),
        ]);

        Rider::create([
            'user_id'        => $riderUser4->id,
            'vehicle_type'   => 'bike',
            'vehicle_number' => 'LES-3456',
            'status'         => 'active',
            'last_lat'       => 31.5100,
            'last_lng'       => 74.3400,
        ]);

        $this->command->info('✅ Admin + 4 Riders seeded successfully!');
        $this->command->info('----------------------------------------');
        $this->command->info('Admin Login  → admin@delivery.com / password');
        $this->command->info('Rider Login  → ali.rider@delivery.com / password');
        $this->command->info('Rider Login  → usman.rider@delivery.com / password');
        $this->command->info('Rider Login  → bilal.rider@delivery.com / password (inactive)');
        $this->command->info('Rider Login  → hamza.rider@delivery.com / password');
    }
}
