<?php

namespace Tests\Feature;

use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReportTest extends TestCase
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

    public function test_guest_cannot_access_reports_or_exports(): void
    {
        $this->getJson('/api/v1/reports/summary')->assertUnauthorized();
        $this->getJson('/api/v1/reports/monthly')->assertUnauthorized();
        $this->getJson('/api/v1/exports/incoming-letters')->assertUnauthorized();
        $this->getJson('/api/v1/exports/outgoing-letters')->assertUnauthorized();
    }

    public function test_admin_summary_has_system_scope(): void
    {
        IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonPath('data.scope', 'admin');
        $response->assertJsonPath('data.users.total', 3);
        $response->assertJsonPath('data.incoming_letters.total', 1);
        $response->assertJsonStructure([
            'data' => [
                'users' => ['total', 'pending', 'active', 'by_role'],
                'incoming_letters' => ['total', 'registered'],
                'outgoing_letters' => ['total', 'draft'],
                'dispositions' => ['total', 'pending'],
                'templates' => ['total', 'active'],
                'archives' => ['active', 'inactive', 'expired'],
                'signatures' => ['pending', 'signed'],
            ],
        ]);
    }

    public function test_staf_summary_has_operational_scope_only(): void
    {
        Sanctum::actingAs($this->staf);

        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonPath('data.scope', 'staf_tu');
        $response->assertJsonStructure(['data' => ['incoming_letters', 'outgoing_letters', 'templates', 'archives']]);
        $this->assertArrayNotHasKey('users', $response->json('data'));
    }

    public function test_kepala_summary_has_approval_scope_only(): void
    {
        Sanctum::actingAs($this->kepala);

        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonPath('data.scope', 'kepala_sekolah');
        $response->assertJsonStructure(['data' => ['approval_queue', 'outgoing_letters', 'dispositions_to_me', 'my_approvals']]);
        $this->assertArrayNotHasKey('users', $response->json('data'));
        $this->assertArrayNotHasKey('templates', $response->json('data'));
    }

    public function test_monthly_series_shape_and_clamp(): void
    {
        Sanctum::actingAs($this->staf);

        $default = $this->getJson('/api/v1/reports/monthly')->assertOk();
        $this->assertCount(6, $default->json('data.labels'));
        $this->assertCount(2, $default->json('data.series'));

        $clamped = $this->getJson('/api/v1/reports/monthly?months=99')->assertOk();
        $this->assertCount(12, $clamped->json('data.labels'));

        $one = $this->getJson('/api/v1/reports/monthly?months=1')->assertOk();
        $this->assertCount(1, $one->json('data.labels'));

        Sanctum::actingAs($this->kepala);
        $kepala = $this->getJson('/api/v1/reports/monthly')->assertOk();
        $this->assertCount(2, $kepala->json('data.series'));
    }

    public function test_monthly_counts_real_data(): void
    {
        IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        OutgoingLetter::factory()->create(['created_by' => $this->staf->id]);
        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/reports/monthly?months=1')->assertOk();
        $series = collect($response->json('data.series'))->keyBy('label');

        $this->assertSame(1, $series['Surat masuk']['data'][0]);
        $this->assertSame(1, $series['Surat keluar']['data'][0]);
    }

    public function test_export_incoming_letters_xlsx(): void
    {
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'subject' => 'Ekspor',
        ]);
        Sanctum::actingAs($this->staf);

        $response = $this->get('/api/v1/exports/incoming-letters');
        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $response->streamedContent());
        $this->assertStringContainsString('laporan-surat-masuk', $response->headers->get('content-disposition'));
    }

    public function test_export_outgoing_scoped_for_kepala(): void
    {
        OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $this->staf->id,
        ]);
        $reviewed = OutgoingLetter::factory()->create([
            'status' => OutgoingLetter::STATUS_REVIEWED,
            'created_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->kepala);
        $response = $this->get('/api/v1/exports/outgoing-letters');
        $response->assertOk();

        // XLSX is compressed: parse it back to assert real scoping.
        $tmp = tempnam(sys_get_temp_dir(), 'sevars');
        file_put_contents($tmp, $response->streamedContent());
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmp)->getActiveSheet()->toArray();
        unlink($tmp);

        // Header + exactly the one visible (reviewed) row.
        $this->assertCount(2, $rows);
        $this->assertSame($reviewed->subject, $rows[1][3]);
        $this->assertSame('Siap Persetujuan', $rows[1][6]);
    }
}
