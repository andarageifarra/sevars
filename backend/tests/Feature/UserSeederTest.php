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

    public function test_seeder_uses_role_based_gmail_accounts_and_replaces_legacy_seed_addresses(): void
    {
        $this->seed(RoleSeeder::class);
        $stafRoleId = Role::where('slug', Role::STAF_TU)->value('id');
        $adminRoleId = Role::where('slug', Role::ADMIN)->value('id');

        User::factory()->create(['email' => 'admin@sevars.local', 'role_id' => $adminRoleId]);
        User::factory()->create(['email' => 'hata@sevars.local', 'role_id' => $stafRoleId]);
        User::factory()->create(['email' => 'eka@sevars.local']);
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
            'email' => 'hata@gmail.com',
            'role_id' => Role::where('slug', Role::KEPALA_TU)->value('id'),
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'ekarachman@gmail.com',
            'role_id' => Role::where('slug', Role::KEPALA_SEKOLAH)->value('id'),
        ]);

        foreach ([
            'kikisaputra@gmail.com',
            'retnameika@gmail.com',
            'tonikusmana@gmail.com',
        ] as $email) {
            $this->assertDatabaseHas('users', [
                'email' => $email,
                'role_id' => $stafRoleId,
            ]);
        }

        $this->assertDatabaseMissing('users', ['email' => 'admin@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'hata@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'eka@sevars.local']);
        $this->assertDatabaseMissing('users', ['email' => 'pending.staf@sevars.local']);
    }
}
