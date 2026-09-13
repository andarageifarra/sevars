<?php

namespace Tests\Feature;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\Signature;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    private User $kepala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
    }

    private function makeUser(string $roleSlug, string $email, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ], $overrides));
    }

    public function test_suspended_token_blocked_on_protected_route(): void
    {
        $token = $this->staf->createToken('t')->plainTextToken;
        $this->staf->update(['status' => User::STATUS_SUSPENDED]);

        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertForbidden();
    }

    public function test_generic_status_update_revokes_sessions(): void
    {
        $stafToken = $this->staf->createToken('t')->plainTextToken;
        $adminToken = $this->admin->createToken('a')->plainTextToken;

        $this->withHeaders(['Authorization' => "Bearer {$adminToken}"])
            ->patchJson("/api/v1/users/{$this->staf->id}", ['status' => User::STATUS_SUSPENDED])
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $this->staf->id,
            'tokenable_type' => User::class,
        ]);

        // Revoked bearer token must no longer authenticate (fresh guard state).
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$stafToken}"])
            ->assertUnauthorized();
    }

    public function test_reject_revokes_sessions(): void
    {
        $pending = $this->makeUser(Role::STAF_TU, 'pending@example.com', ['status' => User::STATUS_PENDING]);
        $pending->createToken('t');

        Sanctum::actingAs($this->admin);
        $this->patchJson("/api/v1/users/{$pending->id}/reject")->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $pending->id,
        ]);
    }

    public function test_disposition_cannot_skip_pending_to_completed(): void
    {
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Mohon arahan.',
        ])->assertCreated();

        $disp = Disposition::where('incoming_letter_id', $letter->id)->firstOrFail();
        Sanctum::actingAs($this->kepala);
        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", [
            'status' => 'completed',
            'note' => 'Langsung selesai.',
        ])->assertUnprocessable();
        $this->assertSame(Disposition::STATUS_PENDING, $disp->fresh()->status);
    }

    public function test_logout_all_revokes_old_tokens(): void
    {
        $token = $this->staf->createToken('t')->plainTextToken;

        $this->withHeaders(['Authorization' => "Bearer {$token}"])
            ->postJson('/api/v1/logout-all')
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', ['Authorization' => "Bearer {$token}"])
            ->assertUnauthorized();
    }

    public function test_qr_unavailable_for_draft(): void
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);
        $this->getJson("/api/v1/outgoing-letters/{$letter->id}/qr")->assertNotFound();
        $this->assertDatabaseMissing('qr_verifications', [
            'outgoing_letter_id' => $letter->id,
        ]);
    }

    public function test_public_verify_hides_payload_hash(): void
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'letter_number' => '421/999/SMK11/II/2026',
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $this->kepala->id]],
        ])->assertCreated();

        $sig = Signature::where('outgoing_letter_id', $letter->id)->firstOrFail();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/signatures/{$sig->id}/sign")->assertOk();

        $code = $letter->fresh()->qrVerification->code;

        $this->getJson("/api/v1/verify/{$code}")
            ->assertOk()
            ->assertJsonMissing(['payload_hash'])
            ->assertJsonPath('data.active', true);
    }

    public function test_double_sign_returns_conflict(): void
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'letter_number' => '421/998/SMK11/II/2026',
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $this->kepala->id]],
        ])->assertCreated();

        $sig = Signature::where('outgoing_letter_id', $letter->id)->firstOrFail();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/signatures/{$sig->id}/sign")->assertOk();
        // Second attempt on the same slot: policy now sees signed, returns 403 or 409 — both acceptable, never 200.
        $second = $this->postJson("/api/v1/signatures/{$sig->id}/sign");
        $this->assertContains($second->status(), [403, 409]);
    }
}
