<?php

namespace Tests\Feature;

use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\IOFactory;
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
                'archive_breakdown' => [
                    'incoming' => ['by_category', 'by_classification'],
                    'outgoing' => ['by_category', 'by_classification'],
                ],
                'signatures' => ['pending', 'signed'],
            ],
        ]);
    }

    public function test_summary_reports_archives_by_category_and_classification_for_both_letter_types(): void
    {
        $category = Category::factory()->create(['name' => 'Kepegawaian']);
        $classification = ClassificationCode::factory()->create(['code' => 'KP.01', 'title' => 'Kepegawaian']);
        $incoming = IncomingLetter::factory()->create(['created_by' => $this->staf->id]);
        $outgoing = OutgoingLetter::factory()->create(['created_by' => $this->staf->id]);

        Archive::factory()->create([
            'archivable_type' => IncomingLetter::class,
            'archivable_id' => $incoming->id,
            'category_id' => $category->id,
            'classification_code_id' => $classification->id,
            'archived_by' => $this->staf->id,
        ]);
        Archive::factory()->create([
            'archivable_type' => OutgoingLetter::class,
            'archivable_id' => $outgoing->id,
            'archived_by' => $this->staf->id,
        ]);

        Sanctum::actingAs($this->admin);
        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonPath('data.archive_breakdown.incoming.by_category.0.label', 'Kepegawaian');
        $response->assertJsonPath('data.archive_breakdown.incoming.by_category.0.count', 1);
        $response->assertJsonPath('data.archive_breakdown.incoming.by_classification.0.label', 'KP.01 — Kepegawaian');
        $response->assertJsonPath('data.archive_breakdown.outgoing.by_category.0.label', 'Tanpa kategori');
        $response->assertJsonPath('data.archive_breakdown.outgoing.by_classification.0.label', 'Tanpa klasifikasi');
    }

    public function test_staf_summary_has_operational_scope_only(): void
    {
        Sanctum::actingAs($this->staf);

        $response = $this->getJson('/api/v1/reports/summary')->assertOk();

        $response->assertJsonPath('data.scope', 'staf_tu');
        $response->assertJsonStructure([
            'data' => [
                'incoming_letters',
                'outgoing_letters',
                'templates',
                'archives',
                'archive_breakdown' => [
                    'incoming' => ['by_category', 'by_classification'],
                    'outgoing' => ['by_category', 'by_classification'],
                ],
            ],
        ]);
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
        $this->assertCount(6, $default->json('data.month_keys'));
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

    public function test_month_details_return_classification_and_date_scoped_letter_records(): void
    {
        $classification = ClassificationCode::factory()->create(['code' => 'KU.01', 'title' => 'Keuangan']);
        $createdAt = now()->startOfMonth()->addDays(2);
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'classification_code_id' => $classification->id,
            'created_at' => $createdAt,
            'received_date' => $createdAt->toDateString(),
            'subject' => 'Surat masuk terpilih',
        ]);
        OutgoingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'classification_code_id' => $classification->id,
            'created_at' => $createdAt,
            'subject' => 'Surat keluar terpilih',
        ]);
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/reports/month-details?month='.$createdAt->format('Y-m').'&type=incoming')
            ->assertOk()
            ->assertJsonPath('month', $createdAt->format('Y-m'))
            ->assertJsonPath('type', 'incoming')
            ->assertJsonPath('data.data.0.subject', 'Surat masuk terpilih')
            ->assertJsonPath('data.data.0.classification', 'KU.01 — Keuangan')
            ->assertJsonPath('data.data.0.document_date', $createdAt->toDateString());

        $this->getJson('/api/v1/reports/month-details?month='.$createdAt->format('Y-m').'&type=outgoing')
            ->assertOk()
            ->assertJsonPath('data.data.0.subject', 'Surat keluar terpilih')
            ->assertJsonPath('data.data.0.classification', 'KU.01 — Keuangan');
    }

    public function test_month_details_respect_letter_visibility_and_reject_invalid_months(): void
    {
        $month = now()->format('Y-m');
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'status' => IncomingLetter::STATUS_REGISTERED,
            'subject' => 'Tersembunyi',
        ]);
        IncomingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'status' => IncomingLetter::STATUS_VERIFIED,
            'subject' => 'Terlihat',
        ]);
        OutgoingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'status' => OutgoingLetter::STATUS_DRAFT,
            'subject' => 'Draf tersembunyi',
        ]);
        OutgoingLetter::factory()->create([
            'created_by' => $this->staf->id,
            'status' => OutgoingLetter::STATUS_REVIEWED,
            'subject' => 'Telaah terlihat',
        ]);

        Sanctum::actingAs($this->kepala);
        $incoming = $this->getJson("/api/v1/reports/month-details?month={$month}&type=incoming")->assertOk();
        $this->assertSame(['Terlihat'], collect($incoming->json('data.data'))->pluck('subject')->all());
        $outgoing = $this->getJson("/api/v1/reports/month-details?month={$month}&type=outgoing")->assertOk();
        $this->assertSame(['Telaah terlihat'], collect($outgoing->json('data.data'))->pluck('subject')->all());

        $this->getJson('/api/v1/reports/month-details?month=2026-13&type=incoming')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('month');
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
        $rows = IOFactory::load($tmp)->getActiveSheet()->toArray();
        unlink($tmp);

        // Header + exactly the one visible (reviewed) row.
        $this->assertCount(2, $rows);
        $this->assertSame($reviewed->subject, $rows[1][3]);
        $this->assertSame('Siap Persetujuan', $rows[1][6]);
    }
}
