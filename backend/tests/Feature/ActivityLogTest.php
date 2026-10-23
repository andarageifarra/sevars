<?php

namespace Tests\Feature;

use App\Models\IncomingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_guest_cannot_access_logs(): void
    {
        $this->getJson('/api/v1/activity-logs')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_logs(): void
    {
        Sanctum::actingAs($this->staf);
        $this->getJson('/api/v1/activity-logs')->assertForbidden();
    }

    public function test_login_is_logged(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'staf@example.com',
            'password' => 'password',
        ])->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->staf->id,
            'action' => 'auth.login',
        ]);
    }

    public function test_mutations_are_logged_with_subjects(): void
    {
        Sanctum::actingAs($this->staf);

        $letter = $this->postJson('/api/v1/incoming-letters', [
            'registration_number' => 'REG-LOG',
            'letter_number' => '421/1/X/2026',
            'letter_date' => '2026-01-05',
            'received_date' => '2026-01-06',
            'sender' => 'Dinas',
            'subject' => 'Logged',
            'letter_nature' => 'urgent',
        ])->assertCreated();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->staf->id,
            'action' => 'incoming-letters.create',
            'subject_type' => IncomingLetter::class,
            'subject_id' => $letter->json('data.id'),
        ]);
    }

    public function test_admin_lists_and_filters_logs(): void
    {
        $this->postJson('/api/v1/login', [
            'email' => 'staf@example.com',
            'password' => 'password',
        ])->assertOk();

        Sanctum::actingAs($this->admin);

        $list = $this->getJson('/api/v1/activity-logs')->assertOk();
        $this->assertNotEmpty($list->json('data'));
        $list->assertJsonStructure(['data' => [['id', 'user', 'action', 'description', 'created_at']]]);

        $filtered = $this->getJson('/api/v1/activity-logs?action=auth.login')->assertOk();
        foreach ($filtered->json('data') as $row) {
            $this->assertSame('auth.login', $row['action']);
        }

        $searched = $this->getJson('/api/v1/activity-logs?search=staf@example.com')->assertOk();
        $this->assertNotEmpty($searched->json('data'));

        $this->getJson('/api/v1/activity-logs/actions')->assertOk()
            ->assertJsonFragment(['auth.login']);
    }
}
