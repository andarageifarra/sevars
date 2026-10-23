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
}
