<?php

namespace Tests\Feature;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    public function test_public_profile_photo_route_serves_file_from_public_disk(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'avatar-bytes');

        $response = $this->get('/api/v1/profile-photos/avatar.jpg');

        $response->assertOk();
        $response->assertHeader('content-length', '12');
    }

    public function test_public_profile_photo_route_returns_not_found_for_missing_file(): void
    {
        Storage::fake('public');

        $this->get('/api/v1/profile-photos/missing.jpg')->assertNotFound();
    }

    public function test_user_resource_uses_public_profile_photo_route(): void
    {
        $user = new User;
        $user->profile_photo_path = 'profile-photos/avatar.jpg';

        $request = Request::create('https://api.sevars.my.id/api/v1/me', 'GET');
        $data = (new UserResource($user))->toArray($request);

        $this->assertSame('https://api.sevars.my.id/api/v1/profile-photos/avatar.jpg', $data['profile_photo_url']);
    }
}
