<?php

namespace Tests\Feature;

use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\Role;
use App\Models\Signature;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SigningTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    private User $kepala;

    private User $signerB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
        $this->signerB = $this->makeUser(Role::STAF_TU, 'signerb@example.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function issuedLetter(): OutgoingLetter
    {
        return OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'letter_number' => '421/'.fake()->unique()->numerify('###').'/SMK11/II/2026',
            'created_by' => $this->staf->id,
        ]);
    }

    public function test_staf_initiates_sequential_signing(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'sequential',
            'signers' => [
                ['user_id' => $this->kepala->id, 'order' => 1],
                ['user_id' => $this->signerB->id, 'order' => 2],
            ],
        ])->assertCreated()->assertJsonPath('data.signing_mode', 'sequential');

        $this->assertDatabaseCount('signatures', 2);
        // Second initiation is blocked — one round per letter.
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'sequential',
            'signers' => [['user_id' => $this->kepala->id, 'order' => 1]],
        ])->assertForbidden();
    }

    public function test_sequential_turn_taking_and_completion(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'sequential',
            'signers' => [
                ['user_id' => $this->kepala->id, 'order' => 1],
                ['user_id' => $this->signerB->id, 'order' => 2],
            ],
        ])->assertCreated();

        $second = Signature::where('outgoing_letter_id', $letter->id)
            ->where('signer_id', $this->signerB->id)->firstOrFail();
        $first = Signature::where('outgoing_letter_id', $letter->id)
            ->where('signer_id', $this->kepala->id)->firstOrFail();

        // Signer B cannot jump the queue.
        Sanctum::actingAs($this->signerB);
        $this->postJson("/api/v1/signatures/{$second->id}/sign")->assertForbidden();

        // Signer A signs.
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/signatures/{$first->id}/sign")
            ->assertOk()->assertJsonPath('data.status', 'signed');
        $this->assertSame(OutgoingLetter::STATUS_ISSUED, $letter->fresh()->status);

        // Now B's turn; completion signs the letter and activates QR.
        Sanctum::actingAs($this->signerB);
        $this->postJson("/api/v1/signatures/{$second->id}/sign")
            ->assertOk()->assertJsonPath('data.status', 'signed');

        $fresh = $letter->fresh();
        $this->assertSame(OutgoingLetter::STATUS_SIGNED, $fresh->status);
        $this->assertNotNull($fresh->signed_at);
        $this->assertTrue($fresh->qrVerification->is_active);
        $this->assertNotNull($second->fresh()->payload_hash);
    }

    public function test_parallel_signing_any_order(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [
                ['user_id' => $this->kepala->id],
                ['user_id' => $this->signerB->id],
            ],
        ])->assertCreated();

        $second = Signature::where('outgoing_letter_id', $letter->id)
            ->where('signer_id', $this->signerB->id)->firstOrFail();

        // Parallel: second signer may sign first.
        Sanctum::actingAs($this->signerB);
        $this->postJson("/api/v1/signatures/{$second->id}/sign")->assertOk();
        $this->assertSame(OutgoingLetter::STATUS_ISSUED, $letter->fresh()->status);
    }

    public function test_stranger_cannot_sign(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $this->kepala->id]],
        ])->assertCreated();

        $signature = Signature::firstOrFail();
        Sanctum::actingAs($this->signerB);
        $this->postJson("/api/v1/signatures/{$signature->id}/sign")->assertForbidden();
    }

    public function test_inactive_signer_rejected_at_initiation(): void
    {
        $letter = $this->issuedLetter();
        $pending = $this->makeUser(Role::STAF_TU, 'pending@example.com');
        $pending->forceFill(['status' => User::STATUS_PENDING])->save();

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $pending->id]],
        ])->assertUnprocessable();
    }

    public function test_my_signatures_queue(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $this->kepala->id]],
        ])->assertCreated();

        Sanctum::actingAs($this->kepala);
        $this->getJson('/api/v1/my-signatures')->assertOk()->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->signerB);
        $this->getJson('/api/v1/my-signatures')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_qr_verify_public_flow(): void
    {
        $letter = $this->issuedLetter();
        $qr = QrVerification::forceCreate(['outgoing_letter_id' => $letter->id, 'code' => 'SEVARS-TESTCODE01']);

        // Unknown code.
        $this->getJson('/api/v1/verify/SEVARS-NOPE123456')->assertNotFound();

        // Inactive code: found but not verifiable, no scan counted.
        $this->getJson('/api/v1/verify/SEVARS-TESTCODE01')
            ->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(0, $qr->fresh()->scan_count);

        // Active code verifies and counts scans.
        $qr->forceFill(['is_active' => true, 'activated_at' => now()])->save();
        $letter->forceFill(['status' => OutgoingLetter::STATUS_SIGNED, 'signed_at' => now()])->save();

        $this->getJson('/api/v1/verify/SEVARS-TESTCODE01')
            ->assertOk()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.letter.letter_number', $letter->letter_number);
        $this->assertSame(1, $qr->fresh()->scan_count);
    }

    public function test_qr_endpoint_requires_view_permission(): void
    {
        $letter = $this->issuedLetter();

        Sanctum::actingAs($this->staf);
        $this->getJson("/api/v1/outgoing-letters/{$letter->id}/qr")
            ->assertOk()->assertJsonStructure(['data' => ['code', 'url', 'svg']]);

        // Kepala cannot see pre-review letters, hence no QR either.
        $draft = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->kepala);
        $this->getJson("/api/v1/outgoing-letters/{$draft->id}/qr")->assertForbidden();
    }
}
