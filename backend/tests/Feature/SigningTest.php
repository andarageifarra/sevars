<?php

namespace Tests\Feature;

use App\Models\ClassificationCode;
use App\Models\OutgoingLetter;
use App\Models\QrVerification;
use App\Models\Role;
use App\Models\Signature;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
        Storage::fake('public');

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
            'status' => OutgoingLetter::STATUS_APPROVED,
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
        ])->assertNotFound();
        $this->assertDatabaseCount('signatures', 0);
    }

    public function test_sequential_turn_taking_keeps_letter_approved_until_signed_document(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'sequential',
            'signers' => [
                ['user_id' => $this->kepala->id, 'order' => 1],
                ['user_id' => $this->signerB->id, 'order' => 2],
            ],
        ])->assertNotFound();
        $this->assertSame(OutgoingLetter::STATUS_APPROVED, $letter->fresh()->status);
        $this->assertDatabaseCount('signatures', 0);
    }

    public function test_parallel_signing_does_not_finalize_signed_status(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [
                ['user_id' => $this->kepala->id],
                ['user_id' => $this->signerB->id],
            ],
        ])->assertNotFound();
        $this->assertSame(OutgoingLetter::STATUS_APPROVED, $letter->fresh()->status);
        $this->assertDatabaseCount('signatures', 0);
    }

    public function test_stranger_cannot_sign(): void
    {
        $letter = $this->issuedLetter();
        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/signing", [
            'mode' => 'parallel',
            'signers' => [['user_id' => $this->kepala->id]],
        ])->assertNotFound();
        $this->assertDatabaseCount('signatures', 0);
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
        ])->assertNotFound();
        $this->assertDatabaseCount('signatures', 0);
    }

    public function test_pending_signatures_are_visible_in_my_signature_queue(): void
    {
        $letter = $this->issuedLetter();
        $signature = Signature::factory()->create([
            'outgoing_letter_id' => $letter->id,
            'signer_id' => $this->kepala->id,
            'mode' => Signature::MODE_PARALLEL,
        ]);
        Sanctum::actingAs($this->kepala);

        $this->getJson('/api/v1/my-signatures')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $signature->id);
    }

    public function test_qr_verify_public_flow(): void
    {
        Storage::fake();
        $letter = $this->issuedLetter();
        $letter->forceFill(['classification_code_id' => ClassificationCode::factory()->create()->id])->save();
        $qr = QrVerification::forceCreate(['outgoing_letter_id' => $letter->id, 'code' => 'SEVARS-TESTCODE01']);

        // Unknown code.
        $this->getJson('/api/v1/verify/SEVARS-NOPE123456')->assertNotFound();

        // Inactive code: found but not verifiable, no scan counted.
        $this->getJson('/api/v1/verify/SEVARS-TESTCODE01')
            ->assertOk()->assertJsonPath('data.active', false);
        $this->assertSame(0, $qr->fresh()->scan_count);

        $signaturePath = UploadedFile::fake()->image('signature.png')->store('signature-images', 'public');
        $this->kepala->forceFill(['signature_image_path' => $signaturePath])->save();
        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/tte", [
            'password' => 'password',
            'signature_type' => 'electronic',
        ])->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_SIGNED);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/outgoing-letters/{$letter->id}/issue", [])
            ->assertOk()->assertJsonPath('data.status', OutgoingLetter::STATUS_ISSUED);

        $this->getJson('/api/v1/verify/SEVARS-TESTCODE01')
            ->assertOk()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.letter.letter_number', $letter->fresh()->letter_number);
        $this->assertSame(1, $qr->fresh()->scan_count);
    }

    public function test_qr_endpoint_requires_view_permission(): void
    {
        $letter = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_ISSUED,
            'letter_number' => '421/'.fake()->unique()->numerify('###').'/SMK11/II/2026',
            'created_by' => $this->staf->id,
        ]);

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
