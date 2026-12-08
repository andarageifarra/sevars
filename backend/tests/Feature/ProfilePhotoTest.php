<?php

namespace Tests\Feature;

use App\Http\Resources\UserResource;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_guest_receives_401_for_profile_photo_and_signature_image_routes(): void
    {
        $this->getJson('/api/v1/profile-photos/avatar.jpg')->assertUnauthorized();
        $this->getJson('/api/v1/signature-images/signature.png')->assertUnauthorized();
    }

    public function test_authenticated_user_can_load_profile_photo_and_signature_images(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'avatar-bytes');
        Storage::disk('public')->put('signature-images/signature.png', 'signature-bytes');
        $user = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/profile-photos/avatar.jpg')
            ->assertOk()
            ->assertHeader('content-length', '12');

        $this->getJson('/api/v1/signature-images/signature.png')
            ->assertOk()
            ->assertHeader('content-length', '15');
    }

    public function test_user_resource_uses_profile_photo_endpoint(): void
    {
        $user = new User;
        $user->profile_photo_path = 'profile-photos/avatar.jpg';

        $request = Request::create('https://api.sevars.my.id/api/v1/me', 'GET');
        $data = (new UserResource($user))->toArray($request);

        $this->assertSame('https://api.sevars.my.id/api/v1/profile-photos/avatar.jpg', $data['profile_photo_url']);
    }
}
