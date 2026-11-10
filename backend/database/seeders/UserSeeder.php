<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Seed role-based development accounts for SMKN 11 Bandung.
     */
    public function run(): void
    {
        $password = Hash::make('password123');

        $adminRole = Role::where('slug', Role::ADMIN)->firstOrFail();
        $stafRole = Role::where('slug', Role::STAF_TU)->firstOrFail();
        $kepalaTuRole = Role::where('slug', Role::KEPALA_TU)->firstOrFail();
        $kepalaRole = Role::where('slug', Role::KEPALA_SEKOLAH)->firstOrFail();

        $admin = $this->upsertSeedAccount(
            'andarageifarra@gmail.com',
            ['admin@sevars.local'],
            [
                'name' => 'Andara Geifarra',
                'password' => $password,
                'role_id' => $adminRole->id,
                'position' => 'Administrator Sistem',
                'status' => User::STATUS_ACTIVE,
                'approved_at' => now(),
            ]
        );

        $this->upsertSeedAccount(
            'hata@gmail.com',
            ['hata@sevars.local'],
            [
                'name' => 'Hata, S.Kom.',
                'password' => $password,
                'role_id' => $kepalaTuRole->id,
                'position' => 'Kepala Tata Usaha',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        $this->upsertSeedAccount(
            'ekarachman@gmail.com',
            ['eka@sevars.local'],
            [
                'name' => 'Eka Rachman, S.Kom., M.M.Pd.',
                'password' => $password,
                'role_id' => $kepalaRole->id,
                'nip' => '197704102011011001',
                'position' => 'Kepala Sekolah',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        foreach ([
            ['email' => 'kikisaputra@gmail.com', 'name' => 'Kiki Saputra'],
            ['email' => 'retnameika@gmail.com', 'name' => 'Retna Meika'],
            ['email' => 'tonikusmana@gmail.com', 'name' => 'Toni Kusmana'],
        ] as $staff) {
            $this->upsertSeedAccount(
                $staff['email'],
                [],
                [
                    'name' => $staff['name'],
                    'password' => $password,
                    'role_id' => $stafRole->id,
                    'position' => 'Staf Tata Usaha',
                    'status' => User::STATUS_ACTIVE,
                    'approved_by' => $admin->id,
                    'approved_at' => now(),
                ]
            );
        }

        User::query()
            ->where('email', 'pending.staf@sevars.local')
            ->where('name', 'Pending Staf (Seed)')
            ->where('position', 'Staf TU (Seed)')
            ->delete();
    }

    /**
     * @param  list<string>  $legacyEmails
     * @param  array<string, mixed>  $attributes
     */
    private function upsertSeedAccount(string $email, array $legacyEmails, array $attributes): User
    {
        $user = User::query()
            ->whereIn('email', [$email, ...$legacyEmails])
            ->first();

        if ($user === null) {
            return User::create(['email' => $email, ...$attributes]);
        }

        $user->forceFill(['email' => $email, ...$attributes])->save();

        return $user;
    }
}
