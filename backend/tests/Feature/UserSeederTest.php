<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_migrates_existing_accounts_to_role_emails_without_replacing_rows(): void
    {
        $this->seed(RoleSeeder::class);
        $stafRoleId = Role::where('slug', Role::STAF_TU)->value('id');
        $adminRoleId = Role::where('slug', Role::ADMIN)->value('id');

        User::factory()->create(['email' => 'admin@sevars.local', 'role_id' => $adminRoleId]);
        $hata = User::factory()->create(['email' => 'hata@sevars.local', 'role_id' => $stafRoleId]);
        $dadan = User::factory()->create(['email' => 'eka@sevars.local', 'nip' => '197704102011011001']);
        $kiki = User::factory()->create(['email' => 'kikisaputra@gmail.com']);
        $retna = User::factory()->create(['email' => 'retna.tu@example.local']);
        $toni = User::factory()->create(['email' => 'tonikusmana@gmail.com']);
        User::factory()->create([
            'email' => 'pending.staf@sevars.local',
            'name' => 'Pending Staf (Seed)',
            'position' => 'Staf TU (Seed)',
        ]);

        $this->seed(UserSeeder::class);

        $this->assertDatabaseHas('users', [
            'email' => 'andarageifarra@gmail.com',
            'role_id' => $adminRoleId,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $hata->id,
            'email' => 'hata.katu@gmail.com',
            'name' => 'Hata, S.Kom',
            'nip' => '197507212014101003',
            'role_id' => Role::where('slug', Role::KEPALA_TU)->value('id'),
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $dadan->id,
            'email' => 'dadan.kepsek@gmail.com',
            'name' => 'Dadan Hermawan, S.Pd., M.T',
            'nip' => null,
            'role_id' => Role::where('slug', Role::KEPALA_SEKOLAH)->value('id'),
        ]);

        foreach ([
            [
                'user' => $kiki,
                'email' => 'kiki.tu@gmail.com',
                'name' => 'Kiki Saputra',
                'nip' => '197911102014111001',
            ],
            [
                'user' => $retna,
                'email' => 'retna.tu@gmail.com',
                'name' => 'Retna Meika Kadarsari',
                'nip' => '197905222014082002',
            ],
            [
                'user' => $toni,
                'email' => 'toni.tu@gmail.com',
                'name' => 'Toni Kusmana',
                'nip' => '198005092014081001',
            ],
        ] as $account) {
            $this->assertDatabaseHas('users', [
                'id' => $account['user']->id,
                'email' => $account['email'],
                'name' => $account['name'],
                'nip' => $account['nip'],
                'role_id' => $stafRoleId,
            ]);
        }

        $this->assertDatabaseMissing('users', ['email' => 'admin@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'hata@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'hata@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'ekarachman@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'eka@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'kikisaputra@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'retna.tu@example.local']);
        $this->assertDatabaseMissing('users', ['email' => 'retnameika@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'tonikusmana@gmail.com']);
        $this->assertDatabaseMissing('users', ['email' => 'pending.staf@sevars.local']);
    }
}
