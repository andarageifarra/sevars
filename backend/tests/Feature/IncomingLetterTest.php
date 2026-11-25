<?php

namespace Tests\Feature;

use App\Models\ClassificationCode;
use App\Models\IncomingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IncomingLetterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $staf;

    private User $kepala;

    private User $kepalaTu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->makeUser(Role::ADMIN, 'admin@example.com');
        $this->staf = $this->makeUser(Role::STAF_TU, 'staf@example.com');
        $this->kepalaTu = $this->makeUser(Role::KEPALA_TU, 'kepala-tu@example.com');
        $this->kepala = $this->makeUser(Role::KEPALA_SEKOLAH, 'kepala@example.com');
    }

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'registration_number' => 'REG-0001',
            'letter_number' => '421/1/SMK11/I/2026',
            'letter_date' => '2026-01-05',
            'received_date' => '2026-01-06',
            'sender' => 'Dinas Pendidikan',
            'subject' => 'Undangan rapat',
            'priority' => 'normal',
            'letter_nature' => 'urgent',
            'classification_code_id' => ClassificationCode::factory()->create()->id,
        ], $overrides);
    }

    public function test_guest_cannot_access_letters(): void
    {
        $this->getJson('/api/v1/incoming-letters')->assertUnauthorized();
        $this->postJson('/api/v1/incoming-letters', $this->payload())->assertUnauthorized();
    }

    public function test_staf_can_create_letter_with_file(): void
    {
        Storage::fake();
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/incoming-letters', array_merge(
            $this->payload(),
            ['file' => UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf')]
        ))->assertCreated();

        $this->assertDatabaseHas('incoming_letters', [
            'registration_number' => $response->json('data.registration_number'),
            'status' => IncomingLetter::STATUS_REGISTERED,
            'created_by' => $this->staf->id,
        ]);

        $path = IncomingLetter::firstWhere('registration_number', $response->json('data.registration_number'))->file_path;
        Storage::assertExists($path);
        // Storage path is generated — never the raw client name.
        $this->assertStringNotContainsString('surat.pdf', $path);
        $response->assertJsonPath('data.file.name', 'surat.pdf');
        $response->assertJsonMissingPath('data.file_path');
    }

    public function test_staf_can_record_a_letter_with_normal_nature(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/incoming-letters', $this->payload([
            'registration_number' => 'REG-BIASA',
            'letter_nature' => 'normal',
        ]))->assertCreated()
            ->assertJsonPath('data.letter_nature', 'normal');
    }

    public function test_kepala_tu_verifies_letter_and_notifies_principal(): void
    {
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);

        Sanctum::actingAs($this->staf);
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/verify")->assertForbidden();

        Sanctum::actingAs($this->kepalaTu);
        $this->postJson("/api/v1/incoming-letters/{$letter->id}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', IncomingLetter::STATUS_VERIFIED)
            ->assertJsonPath('data.verified_by.id', $this->kepalaTu->id);

        $this->assertDatabaseHas('incoming_letters', [
            'id' => $letter->id,
            'status' => IncomingLetter::STATUS_VERIFIED,
            'verified_by' => $this->kepalaTu->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->kepala->id,
            'type' => 'incoming.needs_disposition',
            'related_id' => $letter->id,
        ]);
    }

    public function test_validation_rejects_invalid_data(): void
    {
        Sanctum::actingAs($this->staf);

        // Missing required + received before letter date.
        $this->postJson('/api/v1/incoming-letters', [
            'letter_date' => '2026-01-06',
            'received_date' => '2026-01-05',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'letter_number',
            'sender',
            'subject',
            'received_date',
            'letter_nature',
        ]);

        $response = $this->postJson('/api/v1/incoming-letters', $this->payload())
            ->assertCreated();
        $this->assertStringStartsWith('IN-', $response->json('data.registration_number'));
    }

    public function test_kepala_and_admin_cannot_create_letters(): void
    {
        Sanctum::actingAs($this->kepala);
        $this->postJson('/api/v1/incoming-letters', $this->payload(['registration_number' => 'REG-K']))
            ->assertForbidden();

        Sanctum::actingAs($this->admin);
        $this->postJson('/api/v1/incoming-letters', $this->payload(['registration_number' => 'REG-A']))
            ->assertForbidden();

        $this->assertDatabaseMissing('incoming_letters', ['registration_number' => 'REG-K']);
    }

    public function test_invalid_file_rejected(): void
    {
        Storage::fake();
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/incoming-letters', array_merge(
            $this->payload(),
            ['file' => UploadedFile::fake()->create('evil.exe', 100, 'application/x-msdownload')]
        ))->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertDatabaseMissing('incoming_letters', ['registration_number' => 'REG-0001']);
    }

    public function test_staf_can_update_but_status_is_system_managed(): void
    {
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        Sanctum::actingAs($this->staf);

        $this->patchJson("/api/v1/incoming-letters/{$letter->id}", [
            'subject' => 'Perihal diperbarui',
            'status' => IncomingLetter::STATUS_ARCHIVED,
        ])->assertOk()->assertJsonPath('data.subject', 'Perihal diperbarui');

        // Client-supplied status is ignored, not applied.
        $this->assertSame(IncomingLetter::STATUS_REGISTERED, $letter->fresh()->status);
    }

    public function test_kepala_cannot_update_or_delete(): void
    {
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        Sanctum::actingAs($this->kepala);

        $this->patchJson("/api/v1/incoming-letters/{$letter->id}", ['subject' => 'X'])->assertForbidden();
        $this->deleteJson("/api/v1/incoming-letters/{$letter->id}")->assertForbidden();
        $this->assertDatabaseHas('incoming_letters', ['id' => $letter->id]);
    }

    public function test_staf_can_delete_letter_and_file(): void
    {
        Storage::fake();
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        $letter->forceFill([
            'file_path' => UploadedFile::fake()->create('a.pdf', 50, 'application/pdf')->store('incoming-letters'),
            'file_name' => 'a.pdf',
        ])->save();
        Storage::assertExists($letter->file_path);

        Sanctum::actingAs($this->staf);
        $this->deleteJson("/api/v1/incoming-letters/{$letter->id}")->assertOk();

        $this->assertDatabaseMissing('incoming_letters', ['id' => $letter->id]);
        Storage::assertMissing($letter->file_path);
    }

    public function test_kepala_can_view_incoming_registry_for_disposition(): void
    {
        $mine = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        $other = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        $mine->dispositions()->forceCreate([
            'from_user_id' => $this->staf->id,
            'to_user_id' => $this->kepala->id,
            'instruction' => 'Mohon arahan.',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->kepala);

        $this->getJson("/api/v1/incoming-letters/{$mine->id}")->assertOk();
        $this->getJson("/api/v1/incoming-letters/{$other->id}")->assertForbidden();

        $list = $this->getJson('/api/v1/incoming-letters')->assertOk();
        $ids = collect($list->json('data'))->pluck('id')->all();
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_file_download_authorization(): void
    {
        Storage::fake();
        $letter = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        $letter->forceFill([
            'status' => IncomingLetter::STATUS_VERIFIED,
            'verified_by' => $this->kepalaTu->id,
            'verified_at' => now(),
        ])->save();
        $letter->forceFill([
            'file_path' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf')->store('incoming-letters'),
            'file_name' => 'doc.pdf',
            'file_mime' => 'application/pdf',
            'file_size' => 50,
        ])->save();

        // API guests must send Accept: application/json (the SPA client always does).
        $this->getJson("/api/v1/incoming-letters/{$letter->id}/file")->assertUnauthorized();

        Sanctum::actingAs($this->kepala);
        $this->get("/api/v1/incoming-letters/{$letter->id}/file")
            ->assertOk()
            ->assertHeader('content-disposition');

        Sanctum::actingAs($this->staf);
        $this->get("/api/v1/incoming-letters/{$letter->id}/file")
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_search_and_status_filter(): void
    {
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'sender' => 'Dinas Pendidikan Khusus',
            'subject' => 'Undangan',
            'status' => IncomingLetter::STATUS_REGISTERED,
        ]);
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'sender' => 'Komite',
            'subject' => 'Laporan',
            'status' => IncomingLetter::STATUS_DISPOSED,
        ]);

        Sanctum::actingAs($this->staf);

        $search = $this->getJson('/api/v1/incoming-letters?search=Dinas')->assertOk();
        $this->assertCount(1, $search->json('data'));

        $filtered = $this->getJson('/api/v1/incoming-letters?status=disposed')->assertOk();
        $this->assertCount(1, $filtered->json('data'));
        $this->assertSame('disposed', $filtered->json('data.0.status'));
    }

    public function test_registry_can_filter_by_excel_control_card_nature(): void
    {
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'letter_nature' => 'very_urgent',
        ]);
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'letter_nature' => 'confidential',
        ]);

        Sanctum::actingAs($this->staf);
        $this->getJson('/api/v1/incoming-letters?letter_nature=very_urgent')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.letter_nature', 'very_urgent');

        $this->getJson('/api/v1/incoming-letters?letter_nature=other')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('letter_nature');
    }
}
