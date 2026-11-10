<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\Signature;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SignatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_signer_can_view_and_sign_their_approved_letter_slot(): void
    {
        $this->seed(RoleSeeder::class);
        $signer = User::factory()->create([
            'role_id' => Role::where('slug', Role::STAF_TU)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_APPROVED,
        ]);
        $signature = Signature::factory()->create([
            'outgoing_letter_id' => $letter->id,
            'signer_id' => $signer->id,
            'sign_order' => 1,
        ]);
        Sanctum::actingAs($signer);

        $this->getJson('/api/v1/my-signatures')
            ->assertOk()
            ->assertJsonPath('data.0.id', $signature->id)
            ->assertJsonPath('data.0.is_turn', true);

        $this->postJson("/api/v1/signatures/{$signature->id}/sign")
            ->assertOk()
            ->assertJsonPath('data.id', $signature->id);

        $this->assertDatabaseHas('signatures', [
            'id' => $signature->id,
            'status' => Signature::STATUS_SIGNED,
        ]);
    }
}
