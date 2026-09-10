<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Development seed accounts for SMKN 11 Bandung.
     * All accounts share the documented dev password (see final report).
     */
    public function run(): void
    {
        $password = Hash::make('password123');

        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $stafRole = Role::where('slug', Role::STAF_TU)->firstOrFail();
        $kepalaRole = Role::where('slug', Role::KEPALA_SEKOLAH)->firstOrFail();

        $admin = User::updateOrCreate(
            ['email' => 'admin@sevars.local'],
            [
                'name' => 'Administrator SEVARS',
                'password' => $password,
                'role_id' => $adminRole->id,
                'position' => 'Administrator Sistem',
                'status' => User::STATUS_ACTIVE,
                'approved_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'hata@sevars.local'],
            [
                'name' => 'Hata, S.Kom.',
                'password' => $password,
                'role_id' => $stafRole->id,
                'position' => 'Koordinator Tata Usaha',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        User::updateOrCreate(
            ['email' => 'eka@sevars.local'],
            [
                'name' => 'Eka Rachman, S.Kom., M.M.Pd',
                'password' => $password,
                'role_id' => $kepalaRole->id,
                'position' => 'Kepala Sekolah',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        // Identifiable seed account to exercise the approval queue.
        User::updateOrCreate(
            ['email' => 'pending.staf@sevars.local'],
            [
                'name' => 'Pending Staf (Seed)',
                'password' => $password,
                'role_id' => $stafRole->id,
                'position' => 'Staf TU (Seed)',
                'status' => User::STATUS_PENDING,
                'approved_by' => null,
                'approved_at' => null,
            ]
        );
    }
}
