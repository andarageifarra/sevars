<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserProfileSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_self_service_password_change_requires_a_valid_current_password(): void
    {
        $user = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
            'password' => 'current-password',
        ]);
        Sanctum::actingAs($user);

        $this->patchJson("/api/v1/users/{$user->id}", [
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->patchJson("/api/v1/users/{$user->id}", [
            'current_password' => 'wrong-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));

        $this->patchJson("/api/v1/users/{$user->id}", [
            'current_password' => 'current-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
    }

    public function test_admin_can_set_another_users_password_without_their_current_password(): void
    {
        $admin = User::factory()->create([
            'role_id' => Role::where('slug', Role::ADMIN)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        $target = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/users/{$target->id}", [
            'password' => 'admin-set-password',
            'password_confirmation' => 'admin-set-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('admin-set-password', $target->fresh()->password));
    }
}
