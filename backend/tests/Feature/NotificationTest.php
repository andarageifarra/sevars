<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_list_and_read_own_notifications(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        $notification = UserNotification::create([
            'user_id' => $user->id,
            'type' => 'test',
            'title' => 'Notifikasi uji',
            'message' => 'Pesan uji.',
            'related_type' => 'incoming_letter',
            'related_id' => 10,
        ]);

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread', 1)
            ->assertJsonPath('data.0.id', $notification->id);

        $this->patchJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk();

        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('meta.unread', 0)
            ->assertJsonPath('data.0.id', $notification->id);
    }

    public function test_notification_list_respects_page_size_and_rejects_invalid_values(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        foreach (range(1, 3) as $number) {
            UserNotification::create([
                'user_id' => $user->id,
                'type' => 'test',
                'title' => "Notifikasi {$number}",
                'message' => 'Pesan uji.',
            ]);
        }

        Sanctum::actingAs($user);
        $this->getJson('/api/v1/notifications?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.unread', 3);

        $this->getJson('/api/v1/notifications?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');
    }

    public function test_user_cannot_read_another_users_notification_and_read_all_is_scoped(): void
    {
        $this->seed(RoleSeeder::class);
        $roleId = Role::where('slug', Role::STAF_TU)->value('id');
        $user = User::factory()->create(['role_id' => $roleId, 'status' => User::STATUS_ACTIVE]);
        $otherUser = User::factory()->create(['role_id' => $roleId, 'status' => User::STATUS_ACTIVE]);
        $ownNotification = UserNotification::create([
            'user_id' => $user->id,
            'type' => 'test',
            'title' => 'Milik sendiri',
            'message' => 'Pesan uji.',
        ]);
        $otherNotification = UserNotification::create([
            'user_id' => $otherUser->id,
            'type' => 'test',
            'title' => 'Milik pengguna lain',
            'message' => 'Pesan uji.',
        ]);

        Sanctum::actingAs($user);
        $this->patchJson("/api/v1/notifications/{$otherNotification->id}/read")
            ->assertNotFound();

        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertNotNull($ownNotification->fresh()->read_at);
        $this->assertNull($otherNotification->fresh()->read_at);
    }
}
