<?php

namespace Tests\Feature;

use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LetterTemplateTest extends TestCase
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

    private function makeUser(string $roleSlug, string $email): User
    {
        return User::factory()->create([
            'email' => $email,
            'role_id' => Role::where('slug', $roleSlug)->value('id'),
            'status' => User::STATUS_ACTIVE,
        ]);
    }

    public function test_guest_cannot_access_templates(): void
    {
        $this->getJson('/api/v1/letter-templates')->assertUnauthorized();
        $this->postJson('/api/v1/letter-templates', [])->assertUnauthorized();
    }

    public function test_staf_creates_template_with_extracted_placeholders(): void
    {
        Sanctum::actingAs($this->staf);

        $response = $this->postJson('/api/v1/letter-templates', [
            'name' => 'Surat Tugas',
            'category' => 'Kepegawaian',
            'type' => 'resmi',
            'body' => "Menugaskan {{nama}} pada {{tanggal}}.",
        ])->assertCreated();

        $response->assertJsonPath('data.placeholders', ['nama', 'tanggal']);
        $response->assertJsonPath('data.status', LetterTemplate::STATUS_ACTIVE);
        $this->assertDatabaseHas('letter_templates', ['name' => 'Surat Tugas']);
    }

    public function test_template_validation(): void
    {
        Sanctum::actingAs($this->staf);

        $this->postJson('/api/v1/letter-templates', ['name' => 'X'])
            ->assertUnprocessable()->assertJsonValidationErrors('body');

        $this->postJson('/api/v1/letter-templates', [
            'name' => 'X',
            'body' => 'Isi',
            'status' => 'bogus',
        ])->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_kepala_cannot_manage_but_can_view(): void
    {
        $template = LetterTemplate::factory()->create(['created_by' => $this->admin->id]);
        Sanctum::actingAs($this->kepala);

        $this->getJson('/api/v1/letter-templates')->assertOk();
        $this->getJson("/api/v1/letter-templates/{$template->id}")->assertOk();
        $this->postJson('/api/v1/letter-templates', ['name' => 'X', 'body' => 'Y'])->assertForbidden();
        $this->patchJson("/api/v1/letter-templates/{$template->id}", ['name' => 'Y'])->assertForbidden();
        $this->deleteJson("/api/v1/letter-templates/{$template->id}")->assertForbidden();
    }

    public function test_admin_can_manage_templates(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/v1/letter-templates', [
            'name' => 'Undangan',
            'body' => 'Yth. {{penerima}}',
        ])->assertCreated();
        $id = $created->json('data.id');

        // Body change re-extracts placeholders.
        $this->patchJson("/api/v1/letter-templates/{$id}", ['body' => 'Hadir pada {{hari}} di {{tempat}}.'])
            ->assertOk()
            ->assertJsonPath('data.placeholders', ['hari', 'tempat']);

        $this->deleteJson("/api/v1/letter-templates/{$id}")->assertOk();
        $this->assertDatabaseMissing('letter_templates', ['id' => $id]);
    }

    public function test_deleting_template_preserves_letter_snapshot(): void
    {
        $template = LetterTemplate::factory()->create([
            'body' => 'Tugas {{nama}}.',
            'created_by' => $this->staf->id,
        ]);
        Sanctum::actingAs($this->staf);

        $letter = $this->postJson('/api/v1/outgoing-letters', [
            'registration_number' => 'OUT-SNAPSHOT',
            'subject' => 'Snapshot',
            'template_id' => $template->id,
            'placeholder_values' => ['nama' => 'Budi'],
        ])->assertCreated();

        $this->deleteJson("/api/v1/letter-templates/{$template->id}")->assertOk();

        $fresh = OutgoingLetter::find($letter->json('data.id'));
        $this->assertNull($fresh->template_id);
        $this->assertSame('Tugas Budi.', $fresh->content);
        $this->assertNotNull($fresh->template_name);
    }

    public function test_search_and_filter(): void
    {
        LetterTemplate::factory()->create([
            'name' => 'Surat Tugas Khusus',
            'category' => 'Kepegawaian',
            'status' => LetterTemplate::STATUS_ACTIVE,
            'created_by' => $this->staf->id,
        ]);
        LetterTemplate::factory()->create([
            'name' => 'Arsip Lama',
            'category' => 'Umum',
            'status' => LetterTemplate::STATUS_INACTIVE,
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->staf);

        $this->getJson('/api/v1/letter-templates?search=Tugas')->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/letter-templates?status=inactive')->assertOk()
            ->assertJsonPath('data.0.name', 'Arsip Lama');
    }
}
