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
            'hata.katu@gmail.com',
            ['hata.katu@example.local', 'hata@gmail.com', 'hata@sevars.local'],
            [
                'name' => 'Hata, S.Kom',
                'password' => $password,
                'role_id' => $kepalaTuRole->id,
                'nip' => '197507212014101003',
                'position' => 'Kepala Tata Usaha',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        $this->upsertSeedAccount(
            'dadan.kepsek@gmail.com',
            ['dadan.kepsek@example.local', 'ekarachman@gmail.com', 'eka@sevars.local'],
            [
                'name' => 'Dadan Hermawan, S.Pd., M.T',
                'password' => $password,
                'role_id' => $kepalaRole->id,
                'nip' => null,
                'position' => 'Kepala Sekolah',
                'status' => User::STATUS_ACTIVE,
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]
        );

        foreach ([
            [
                'email' => 'kiki.tu@gmail.com',
                'legacy_emails' => ['kiki.tu@example.local', 'kikisaputra@gmail.com'],
                'name' => 'Kiki Saputra',
                'nip' => '197911102014111001',
            ],
            [
                'email' => 'retna.tu@gmail.com',
                'legacy_emails' => ['retna.tu@example.local', 'retnameika@gmail.com'],
                'name' => 'Retna Meika Kadarsari',
                'nip' => '197905222014082002',
            ],
            [
                'email' => 'toni.tu@gmail.com',
                'legacy_emails' => ['toni.tu@example.local', 'tonikusmana@gmail.com'],
                'name' => 'Toni Kusmana',
                'nip' => '198005092014081001',
            ],
        ] as $staff) {
            $this->upsertSeedAccount(
                $staff['email'],
                $staff['legacy_emails'],
                [
                    'name' => $staff['name'],
                    'password' => $password,
                    'role_id' => $stafRole->id,
                    'nip' => $staff['nip'],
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
