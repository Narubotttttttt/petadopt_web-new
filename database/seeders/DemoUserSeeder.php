<?php

namespace Database\Seeders;

use App\Models\AdoptersProfile;
use App\Models\StaffProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'CawsDemo2026!';

    public function run(): void
    {
        $now = now();

        $demoAdmin = User::updateOrCreate(
            ['email' => 'demo.admin@caws.demo'],
            [
                'name' => 'Demo Admin (Evaluator)',
                'password' => Hash::make(self::DEMO_PASSWORD),
                'role' => 'admin',
                'email_verified_at' => $now,
            ]
        );

        StaffProfile::updateOrCreate(
            ['user_id' => $demoAdmin->id],
            [
                'staff_code' => 'ADM-DEMO',
                'full_name' => $demoAdmin->name,
                'position_title' => 'Evaluator Demo Administrator',
                'status' => 'active',
            ]
        );

        $demoStaff = User::updateOrCreate(
            ['email' => 'demo.staff@caws.demo'],
            [
                'name' => 'Demo Staff (Evaluator)',
                'password' => Hash::make(self::DEMO_PASSWORD),
                'role' => 'staff',
                'email_verified_at' => $now,
            ]
        );

        StaffProfile::updateOrCreate(
            ['user_id' => $demoStaff->id],
            [
                'staff_code' => 'STF-DEMO',
                'full_name' => $demoStaff->name,
                'position_title' => 'Evaluator Demo Staff',
                'status' => 'active',
            ]
        );

        $demoAdopter = User::updateOrCreate(
            ['email' => 'demo.adopter@caws.demo'],
            [
                'name' => 'Demo Adopter (Evaluator)',
                'password' => Hash::make(self::DEMO_PASSWORD),
                'role' => 'adopter',
                'email_verified_at' => $now,
            ]
        );

        AdoptersProfile::updateOrCreate(
            ['user_id' => $demoAdopter->id],
            [
                'adopter_code' => 'ADP-DEMO',
                'full_name' => $demoAdopter->name,
                'email' => $demoAdopter->email,
                'phone' => '09170000000',
                'address' => 'Cagayan de Oro City',
                'city' => 'Cagayan de Oro City',
                'province' => 'Misamis Oriental',
                'status' => 'active',
            ]
        );
    }
}
