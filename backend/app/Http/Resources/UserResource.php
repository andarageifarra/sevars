<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public shape of a user. Never exposes password, tokens, or secrets.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'nip' => $this->nip,
            'rank_grade' => $this->rank_grade,
            'position' => $this->position,
            'phone' => $this->phone,
            'profile_photo_url' => $this->profile_photo_path
                ? $request->getSchemeAndHttpHost().route('api.profile-photos.show', [
                    'filename' => basename($this->profile_photo_path),
                ], false)
                : null,
            'signature_image_url' => $this->signatureImageDataUri()
                ?? ($this->signature_image_path
                ? $request->getSchemeAndHttpHost().route('api.signature-images.show', [
                    'filename' => basename($this->signature_image_path),
                ], false)
                : null),
            'status' => $this->status,
            'role' => $this->whenLoaded('role', fn () => [
                'id' => $this->role->id,
                'slug' => $this->role->slug,
                'name' => $this->role->name,
            ]),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
