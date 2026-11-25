<?php

namespace Tests\Feature;

use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DispositionTest extends TestCase
{
    use RefreshDatabase;

    private User $staf;

    private User $kepala;

    private User $kepalaTu;

    private User $stranger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepalaTu = $this->makeUser(Role::KEPALA_TU, 'kepala-tu@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
        $this->stranger = $this->makeUser(Role::KEPALA_SEKOLAH, 'stranger@example.com');
    }

    private function makeUser(string $roleSlug, string $email, array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ], $overrides));
    }

    private function letter(): IncomingLetter
    {
        return IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
    }

    private function verifiedLetter(): IncomingLetter
    {
        $letter = $this->letter();
        $letter->forceFill([
            'status' => IncomingLetter::STATUS_VERIFIED,
            'verified_by' => $this->kepalaTu->id,
            'verified_at' => now(),
        ])->save();

        return $letter->fresh();
    }

    public function test_guest_cannot_access_dispositions(): void
    {
        $letter = $this->letter();
        $this->getJson("/api/v1/incoming-letters/{$letter->id}/dispositions")->assertUnauthorized();
    }

    public function test_only_kepala_tu_sees_pending_dispositions_that_need_forwarding(): void
    {
        $letter = $this->letter();
        $toForward = Disposition::factory()->create([
            'incoming_letter_id' => $letter->id,
            'from_user_id' => $this->kepala->id,
            'to_user_id' => $this->staf->id,
            'status' => Disposition::STATUS_PENDING,
        ]);
        Disposition::factory()->create([
            'incoming_letter_id' => $letter->id,
            'from_user_id' => $this->kepala->id,
            'to_user_id' => $this->staf->id,
            'status' => Disposition::STATUS_PENDING,
            'forwarded_at' => now(),
        ]);

        Sanctum::actingAs($this->kepalaTu);
        $this->getJson('/api/v1/dispositions/for-forwarding')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $toForward->id);

        Sanctum::actingAs($this->staf);
        $this->getJson('/api/v1/dispositions/for-forwarding')->assertForbidden();
    }

    public function test_staf_cannot_create_disposition_before_principal_review(): void
    {
        $letter = $this->letter();
        Sanctum::actingAs($this->staf);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->kepala->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
        ])->assertForbidden();

        $this->assertDatabaseMissing('dispositions', ['incoming_letter_id' => $letter->id]);
        $this->assertSame(IncomingLetter::STATUS_REGISTERED, $letter->fresh()->status);
    }

    public function test_disposition_to_inactive_user_rejected(): void
    {
        $letter = $this->verifiedLetter();
        $pending = $this->makeUser(Role::STAF_TU, 'pending@example.com', ['status' => User::STATUS_PENDING]);
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $pending->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
        ])->assertUnprocessable()->assertJsonValidationErrors('to_user_id');
    }

    public function test_kepala_can_create_disposition_for_staff(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->staf->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
        ])->assertCreated()->assertJsonPath('data.status', Disposition::STATUS_PENDING);

        $this->assertDatabaseHas('dispositions', [
            'incoming_letter_id' => $letter->id,
            'from_user_id' => $this->kepala->id,
            'to_user_id' => $this->staf->id,
        ]);
    }

    public function test_kepala_can_create_excel_style_multi_unit_and_instruction_disposition(): void
    {
        $this->assertSame([
            'wmm' => 'WMM',
            'kesiswaan' => 'Kesiswaan',
            'kurikulum' => 'Kurikulum',
            'sarana_prasarana' => 'Sarana Prasarana',
            'hubin_humas' => 'Hubin/Humas',
            'kepala_tu' => 'Kepala TU',
            'bp_bk' => 'BP/BK',
            'ketua_program' => 'Ketua Program',
        ], Disposition::allowedTargetUnits());
        $this->assertSame([
            'Proses lebih lanjut',
            'Koordinasi/Konfirmasikan',
            'Masuk ke arsip',
            'Diskusikan dengan Kepala Sekolah',
            'Berikan surat jawaban',
        ], Disposition::allowedInstructions());

        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'assignments' => [
                ['target_unit' => 'wmm', 'to_user_id' => $this->staf->id],
                ['target_unit' => 'kurikulum', 'to_user_id' => $this->kepalaTu->id],
            ],
            'instructions' => [
                'Proses lebih lanjut',
                'Koordinasi/Konfirmasikan',
            ],
            'instruction_note' => 'Koordinasikan sebelum menjawab.',
        ])->assertCreated()
            ->assertJsonPath('data.target_unit', 'wmm')
            ->assertJsonPath('data.instructions.0', 'Proses lebih lanjut')
            ->assertJsonPath('data.instructions.1', 'Koordinasi/Konfirmasikan')
            ->assertJsonCount(2, 'items');

        $this->assertDatabaseCount('dispositions', 2);
        $rows = Disposition::where('incoming_letter_id', $letter->id)->orderBy('id')->get();
        $this->assertSame($rows[0]->batch_id, $rows[1]->batch_id);
        $this->assertSame(['Proses lebih lanjut', 'Koordinasi/Konfirmasikan'], $rows[0]->instructions);
        $this->assertSame('wmm', $rows[0]->target_unit);
        $this->assertSame('kurikulum', $rows[1]->target_unit);
        $this->assertSame(IncomingLetter::STATUS_DISPOSED, $letter->fresh()->status);
    }

    public function test_multi_disposition_rejects_duplicate_or_unknown_excel_options(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'assignments' => [
                ['target_unit' => 'wmm', 'to_user_id' => $this->staf->id],
                ['target_unit' => 'wmm', 'to_user_id' => $this->kepalaTu->id],
            ],
            'instructions' => ['Proses lebih lanjut', 'Instruksi di luar Excel'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['assignments.1.target_unit', 'instructions.1']);

        $this->assertDatabaseMissing('dispositions', ['incoming_letter_id' => $letter->id]);
    }

    public function test_kepala_users_can_view_incoming_registry(): void
    {
        $letter = $this->letter();
        $disp = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Mohon arahan.',
            'status' => Disposition::STATUS_PENDING,
        ]);

        Sanctum::actingAs($this->kepala);
        $this->getJson("/api/v1/incoming-letters/{$letter->id}/dispositions")
            ->assertOk()
            ->assertJsonPath('data.0.id', $disp->id);

        Sanctum::actingAs($this->stranger);
        $this->getJson("/api/v1/incoming-letters/{$letter->id}/dispositions")->assertForbidden();
    }

    public function test_recipient_can_resolve_disposition_notification_target(): void
    {
        $letter = $this->letter();
        $disp = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->kepala->id,
            'to_user_id' => $this->staf->id,
            'instruction' => 'Buka dokumen terkait.',
            'status' => Disposition::STATUS_PENDING,
            'forwarded_at' => now(),
        ]);

        Sanctum::actingAs($this->staf);
        $this->getJson("/api/v1/dispositions/{$disp->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $disp->id)
            ->assertJsonPath('data.incoming_letter_id', $letter->id)
            ->assertJsonPath('data.incoming_letter.id', $letter->id);

        Sanctum::actingAs($this->stranger);
        $this->getJson("/api/v1/dispositions/{$disp->id}")->assertForbidden();
    }

    public function test_recipient_respond_flow_with_transition_rules(): void
    {
        $letter = $this->verifiedLetter();

        Sanctum::actingAs($this->kepala);
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->staf->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
        ])->assertCreated();
        $this->assertSame(IncomingLetter::STATUS_DISPOSED, $letter->fresh()->status);

        $disp = Disposition::where('incoming_letter_id', $letter->id)->firstOrFail();
        Sanctum::actingAs($this->kepalaTu);
        $this->postJson("/api/v1/dispositions/{$disp->id}/forward")->assertOk();
        Sanctum::actingAs($this->staf);

        // Same-state response is not a forward transition.
        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", ['status' => 'pending'])
            ->assertUnprocessable();

        // Completing requires a note.
        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", ['status' => 'completed'])
            ->assertUnprocessable()->assertJsonValidationErrors('note');

        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->assertSame(IncomingLetter::STATUS_IN_PROGRESS, $letter->fresh()->status);

        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", [
            'status' => 'completed',
            'note' => 'Sudah ditindaklanjuti.',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $fresh = $disp->fresh();
        $this->assertSame('Sudah ditindaklanjuti.', $fresh->note);
        $this->assertNotNull($fresh->responded_at);

        // Completed is terminal — even the recipient is stopped by policy.
        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", ['status' => 'in_progress'])
            ->assertForbidden();
    }

    public function test_stranger_cannot_respond(): void
    {
        $letter = $this->letter();
        $disp = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Mohon arahan.',
            'status' => Disposition::STATUS_PENDING,
        ]);
        Sanctum::actingAs($this->stranger);

        $this->patchJson("/api/v1/dispositions/{$disp->id}/respond", ['status' => 'in_progress'])
            ->assertForbidden();
    }

    public function test_sender_edits_instruction_only_while_pending(): void
    {
        $letter = $this->letter();
        $disp = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Awal.',
            'status' => Disposition::STATUS_PENDING,
        ]);

        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/dispositions/{$disp->id}", ['instruction' => 'Koordinasi/Konfirmasikan'])
            ->assertOk();
        $this->assertSame('Koordinasi/Konfirmasikan', $disp->fresh()->instruction);

        // Recipient cannot rewrite the instruction.
        Sanctum::actingAs($this->kepala);
        $this->patchJson("/api/v1/dispositions/{$disp->id}", ['instruction' => 'Masuk ke arsip'])
            ->assertForbidden();

        // After processing starts, the instruction is frozen.
        $disp->forceFill(['status' => Disposition::STATUS_IN_PROGRESS])->save();
        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/dispositions/{$disp->id}", ['instruction' => 'Masuk ke arsip'])
            ->assertForbidden();
    }

    public function test_sender_withdraws_only_while_pending(): void
    {
        $letter = $this->letter();
        $disp = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Awal.',
            'status' => Disposition::STATUS_PENDING,
        ]);

        Sanctum::actingAs($this->staf);
        $this->deleteJson("/api/v1/dispositions/{$disp->id}")->assertOk();
        $this->assertDatabaseMissing('dispositions', ['id' => $disp->id]);

        $disp2 = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Kedua.',
            'status' => Disposition::STATUS_IN_PROGRESS,
        ]);
        $this->deleteJson("/api/v1/dispositions/{$disp2->id}")->assertForbidden();
    }

    public function test_withdrawing_last_unforwarded_disposition_returns_letter_to_verified(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $created = $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
        'to_user_id' => $this->staf->id,
        'target_unit' => 'kurikulum',
        'instruction' => 'Proses lebih lanjut',
        ])->assertCreated();
        $dispositionId = $created->json('data.id');
        $this->assertSame(IncomingLetter::STATUS_DISPOSED, $letter->fresh()->status);

        $this->deleteJson("/api/v1/dispositions/{$dispositionId}")->assertOk();

        $this->assertDatabaseMissing('dispositions', ['id' => $dispositionId]);
        $this->assertSame(IncomingLetter::STATUS_VERIFIED, $letter->fresh()->status);
    }

    public function test_withdrawing_last_open_disposition_completes_letter_when_others_are_done(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $created = $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'assignments' => [
                ['target_unit' => 'kurikulum', 'to_user_id' => $this->staf->id],
                ['target_unit' => 'kesiswaan', 'to_user_id' => $this->kepalaTu->id],
            ],
            'instructions' => ['Proses lebih lanjut'],
        ])->assertCreated();
        $firstId = $created->json('items.0.id');
        $secondId = $created->json('items.1.id');

        Sanctum::actingAs($this->kepalaTu);
        $this->postJson("/api/v1/dispositions/{$firstId}/forward")->assertOk();
        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/dispositions/{$firstId}/respond", [
            'status' => Disposition::STATUS_IN_PROGRESS,
        ])->assertOk();
        $this->patchJson("/api/v1/dispositions/{$firstId}/respond", [
            'status' => Disposition::STATUS_COMPLETED,
            'note' => 'Tindak lanjut selesai.',
        ])->assertOk();

        Sanctum::actingAs($this->kepala);
        $this->deleteJson("/api/v1/dispositions/{$secondId}")->assertOk();

        $this->assertSame(IncomingLetter::STATUS_COMPLETED, $letter->fresh()->status);
    }

    public function test_deadline_is_returned_with_real_status(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $response = $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->staf->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
            'due_at' => now()->addDay()->toDateTimeString(),
        ])->assertCreated();

        $disposition = Disposition::findOrFail($response->json('data.id'));
        $this->assertSame('approaching', $response->json('data.deadline_status'));

        $disposition->forceFill(['due_at' => now()->subDay()])->save();
        $this->assertSame('overdue', $disposition->fresh()->deadlineStatus());
    }

    public function test_letter_is_not_completed_until_all_dispositions_are_completed(): void
    {
        $letter = $this->verifiedLetter();
        Sanctum::actingAs($this->kepala);

        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->staf->id,
            'target_unit' => 'kurikulum',
            'instruction' => 'Proses lebih lanjut',
        ])->assertCreated();
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/dispositions", [
            'to_user_id' => $this->stranger->id,
            'target_unit' => 'kesiswaan',
            'instruction' => 'Koordinasi/Konfirmasikan',
        ])->assertCreated();

        $first = Disposition::where('incoming_letter_id', $letter->id)
            ->where('to_user_id', $this->staf->id)
            ->firstOrFail();
        $second = Disposition::where('incoming_letter_id', $letter->id)
            ->where('to_user_id', $this->stranger->id)
            ->firstOrFail();
        Sanctum::actingAs($this->kepalaTu);
        $this->postJson("/api/v1/dispositions/{$first->id}/forward")->assertOk();
        $this->postJson("/api/v1/dispositions/{$second->id}/forward")->assertOk();
        Sanctum::actingAs($this->staf);
        $this->patchJson("/api/v1/dispositions/{$first->id}/respond", [
            'status' => Disposition::STATUS_IN_PROGRESS,
        ])->assertOk();
        $this->patchJson("/api/v1/dispositions/{$first->id}/respond", [
            'status' => Disposition::STATUS_COMPLETED,
            'note' => 'Tindakan pertama selesai.',
        ])->assertOk();

        $this->assertSame(IncomingLetter::STATUS_IN_PROGRESS, $letter->fresh()->status);
    }

    public function test_deadline_reminder_is_sent_once_per_day(): void
    {
        $letter = $this->letter();
        $disposition = $letter->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Segera diproses.',
            'status' => Disposition::STATUS_PENDING,
            'due_at' => now()->subDay(),
        ]);

        $this->artisan('notifications:deadline-reminders')->assertSuccessful();
        $this->artisan('notifications:deadline-reminders')->assertSuccessful();

        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->kepala->id,
            'type' => 'disposition.deadline_overdue',
            'related_type' => 'disposition',
            'related_id' => $disposition->id,
        ]);
        $this->assertDatabaseCount('notifications', 1);
    }
}
