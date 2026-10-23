<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Archive;
use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterApproval;
use App\Models\Signature;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    /**
     * Role-aware summary built exclusively from real aggregates.
     * Admin sees the system; Staf TU sees operations; Kepala Sekolah
     * sees only approval-related figures.
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return response()->json(['data' => $this->adminSummary()]);
        }

        if ($user->hasRole('kepala_sekolah')) {
            return response()->json(['data' => $this->kepalaSummary($user)]);
        }

        Gate::authorize('viewAny', IncomingLetter::class);

        return response()->json(['data' => $this->stafSummary($user)]);
    }

    /**
     * Monthly series for charts. `months` is clamped to 1–12.
     */
    public function monthly(Request $request): JsonResponse
    {
        $user = $request->user();
        $months = max(1, min(12, (int) $request->input('months', 6)));

        $start = now()->startOfMonth()->subMonths($months - 1);
        $labels = [];
        $buckets = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i);
            $labels[] = $month->locale('id')->isoFormat('MMM YYYY');
            $buckets[] = $month;
        }

        if ($user->isAdmin()) {
            $series = [
                $this->monthlySeries('Surat masuk', IncomingLetter::query(), $buckets),
                $this->monthlySeries('Surat keluar', OutgoingLetter::query(), $buckets),
                $this->monthlySeries('Pengguna baru', User::query(), $buckets),
            ];
        } elseif ($user->hasRole('kepala_sekolah')) {
            $series = [
                $this->monthlySeries('Disposisi diterima', Disposition::where('to_user_id', $user->id), $buckets),
                $this->monthlySeries('Persetujuan diputus', OutgoingLetterApproval::where('approver_id', $user->id), $buckets),
            ];
        } else {
            Gate::authorize('viewAny', IncomingLetter::class);
            $series = [
                $this->monthlySeries('Surat masuk', IncomingLetter::query(), $buckets),
                $this->monthlySeries('Surat keluar', OutgoingLetter::query(), $buckets),
            ];
        }

        return response()->json([
            'data' => [
                'labels' => $labels,
                'month_keys' => array_map(fn (Carbon $month) => $month->format('Y-m'), $buckets),
                'series' => $series,
            ],
        ]);
    }

    public function monthDetails(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', IncomingLetter::class);
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'type' => ['required', Rule::in(['incoming', 'outgoing'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $month = Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
        $dateRange = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $user = $request->user();

        if ($validated['type'] === 'incoming') {
            $query = IncomingLetter::query()
                ->visibleTo($user)
                ->with(['classificationCode:id,code,title', 'archive.category:id,name', 'archive.classificationCode:id,code,title'])
                ->whereBetween('created_at', $dateRange)
                ->orderByDesc('created_at');
            $items = $query->paginate((int) ($validated['per_page'] ?? 20))->through(fn (IncomingLetter $letter) => [
                'id' => $letter->id,
                'type' => 'incoming',
                'registration_number' => $letter->registration_number,
                'letter_number' => $letter->letter_number,
                'subject' => $letter->subject,
                'recorded_at' => $letter->created_at?->toIso8601String(),
                'document_date' => $letter->received_date?->toDateString(),
                'classification' => $letter->archive?->classificationCode?->code
                    ? $letter->archive->classificationCode->code.' — '.$letter->archive->classificationCode->title
                    : ($letter->classificationCode?->code
                        ? $letter->classificationCode->code.' — '.$letter->classificationCode->title
                        : 'Tanpa klasifikasi'),
                'category' => $letter->archive?->category?->name ?? 'Belum diarsipkan',
                'status' => $letter->status,
            ]);
        } else {
            Gate::authorize('viewAny', OutgoingLetter::class);
            $query = OutgoingLetter::query()
                ->visibleTo($user)
                ->with(['classificationCode:id,code,title', 'archive.category:id,name', 'archive.classificationCode:id,code,title'])
                ->whereBetween('created_at', $dateRange)
                ->orderByDesc('created_at');
            $items = $query->paginate((int) ($validated['per_page'] ?? 20))->through(fn (OutgoingLetter $letter) => [
                'id' => $letter->id,
                'type' => 'outgoing',
                'registration_number' => $letter->registration_number,
                'letter_number' => $letter->letter_number,
                'subject' => $letter->subject,
                'recorded_at' => $letter->created_at?->toIso8601String(),
                'document_date' => $letter->issued_at?->toDateString(),
                'classification' => $letter->archive?->classificationCode?->code
                    ? $letter->archive->classificationCode->code.' — '.$letter->archive->classificationCode->title
                    : ($letter->classificationCode?->code
                        ? $letter->classificationCode->code.' — '.$letter->classificationCode->title
                        : 'Tanpa klasifikasi'),
                'category' => $letter->archive?->category?->name ?? 'Belum diarsipkan',
                'status' => $letter->status,
            ]);
        }

        return response()->json([
            'data' => $items,
            'month' => $validated['month'],
            'type' => $validated['type'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function adminSummary(): array
    {
        return [
            'scope' => 'admin',
            'users' => [
                'total' => User::count(),
                'pending' => User::where('status', User::STATUS_PENDING)->count(),
                'active' => User::where('status', User::STATUS_ACTIVE)->count(),
                'by_role' => [
                    'admin' => User::whereHas('role', fn ($q) => $q->where('slug', 'admin'))->count(),
                    'staf_tu' => User::whereHas('role', fn ($q) => $q->where('slug', 'staf_tu'))->count(),
                    'kepala_tu' => User::whereHas('role', fn ($q) => $q->where('slug', 'kepala_tu'))->count(),
                    'kepala_sekolah' => User::whereHas('role', fn ($q) => $q->where('slug', 'kepala_sekolah'))->count(),
                ],
            ],
            'incoming_letters' => $this->statusCounts(IncomingLetter::query(), IncomingLetter::allowedStatuses()),
            'outgoing_letters' => $this->statusCounts(OutgoingLetter::query(), OutgoingLetter::allowedStatuses()),
            'dispositions' => $this->statusCounts(Disposition::query(), Disposition::allowedStatuses()),
            'templates' => [
                'total' => LetterTemplate::count(),
                'active' => LetterTemplate::where('status', LetterTemplate::STATUS_ACTIVE)->count(),
            ],
            'archives' => $this->archivePhases(),
            'archive_breakdown' => $this->archiveBreakdown(),
            'signatures' => [
                'pending' => Signature::where('status', Signature::STATUS_PENDING)->count(),
                'signed' => Signature::where('status', Signature::STATUS_SIGNED)->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stafSummary(User $user): array
    {
        return [
            'scope' => 'staf_tu',
            'incoming_letters' => $this->statusCounts(IncomingLetter::query(), IncomingLetter::allowedStatuses()),
            'outgoing_letters' => $this->statusCounts(OutgoingLetter::query(), OutgoingLetter::allowedStatuses()),
            'my_dispositions_sent' => $this->statusCounts(
                Disposition::where('from_user_id', $user->id), Disposition::allowedStatuses()
            ),
            'dispositions_assigned_to_me' => Disposition::where('to_user_id', $user->id)
                ->where('status', Disposition::STATUS_PENDING)->count(),
            'dispositions_active' => Disposition::where('to_user_id', $user->id)
                ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])->count(),
            'deadlines_approaching' => Disposition::where('to_user_id', $user->id)
                ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
                ->whereNotNull('due_at')
                ->whereBetween('due_at', [now(), now()->addDays(3)])->count(),
            'deadlines_overdue' => Disposition::where('to_user_id', $user->id)
                ->whereIn('status', [Disposition::STATUS_PENDING, Disposition::STATUS_IN_PROGRESS])
                ->whereNotNull('due_at')
                ->where('due_at', '<', now())->count(),
            'my_pending_signatures' => Signature::where('signer_id', $user->id)
                ->where('status', Signature::STATUS_PENDING)->count(),
            'templates' => [
                'active' => LetterTemplate::where('status', LetterTemplate::STATUS_ACTIVE)->count(),
            ],
            'archives' => $this->archivePhases(),
            'archive_breakdown' => $this->archiveBreakdown(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kepalaSummary(User $user): array
    {
        return [
            'scope' => 'kepala_sekolah',
            'approval_queue' => OutgoingLetter::where('status', OutgoingLetter::STATUS_REVIEWED)->count(),
            'outgoing_letters' => [
                'total' => OutgoingLetter::query()->visibleTo($user)->count(),
                'reviewed' => OutgoingLetter::query()->visibleTo($user)->where('status', OutgoingLetter::STATUS_REVIEWED)->count(),
                'approved' => OutgoingLetter::where('status', OutgoingLetter::STATUS_APPROVED)->count(),
                'issued' => OutgoingLetter::where('status', OutgoingLetter::STATUS_ISSUED)->count(),
                'signed' => OutgoingLetter::where('status', OutgoingLetter::STATUS_SIGNED)->count(),
            ],
            'dispositions_to_me' => $this->statusCounts(
                Disposition::where('to_user_id', $user->id), Disposition::allowedStatuses()
            ),
            'my_pending_signatures' => Signature::where('signer_id', $user->id)
                ->where('status', Signature::STATUS_PENDING)->count(),
            'my_approvals' => [
                'approved' => OutgoingLetterApproval::where('approver_id', $user->id)
                    ->where('decision', OutgoingLetterApproval::DECISION_APPROVED)->count(),
                'rejected' => OutgoingLetterApproval::where('approver_id', $user->id)
                    ->where('decision', OutgoingLetterApproval::DECISION_REJECTED)->count(),
            ],
        ];
    }

    /**
     * @param  string[]  $statuses
     * @return array<string, mixed>
     */
    private function statusCounts(Builder $query, array $statuses): array
    {
        $counts = ['total' => (clone $query)->count()];
        foreach ($statuses as $status) {
            $counts[$status] = (clone $query)->where('status', $status)->count();
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function archivePhases(): array
    {
        return [
            'active' => Archive::query()->phase(Archive::PHASE_ACTIVE)->count(),
            'inactive' => Archive::query()->phase(Archive::PHASE_INACTIVE)->count(),
            'expired' => Archive::query()->phase(Archive::PHASE_EXPIRED)->count(),
        ];
    }

    /**
     * @return array<string, array{by_category: array<int, array{label: string, count: int}>, by_classification: array<int, array{label: string, count: int}>}>
     */
    private function archiveBreakdown(): array
    {
        $breakdown = [];

        foreach ([
            'incoming' => IncomingLetter::class,
            'outgoing' => OutgoingLetter::class,
        ] as $kind => $model) {
            $categories = Archive::query()
                ->where('archives.archivable_type', $model)
                ->leftJoin('categories', 'categories.id', '=', 'archives.category_id')
                ->selectRaw('categories.name as label, COUNT(archives.id) as count')
                ->groupBy('categories.id', 'categories.name')
                ->orderBy('categories.name')
                ->get()
                ->map(fn ($row) => [
                    'label' => $row->label ?? 'Tanpa kategori',
                    'count' => (int) $row->count,
                ])
                ->values()
                ->all();

            $classifications = Archive::query()
                ->where('archives.archivable_type', $model)
                ->leftJoin('classification_codes', 'classification_codes.id', '=', 'archives.classification_code_id')
                ->selectRaw('classification_codes.code, classification_codes.title, COUNT(archives.id) as count')
                ->groupBy('classification_codes.id', 'classification_codes.code', 'classification_codes.title')
                ->orderBy('classification_codes.code')
                ->get()
                ->map(fn ($row) => [
                    'label' => $row->code !== null
                        ? "{$row->code} — {$row->title}"
                        : 'Tanpa klasifikasi',
                    'count' => (int) $row->count,
                ])
                ->values()
                ->all();

            $breakdown[$kind] = [
                'by_category' => $categories,
                'by_classification' => $classifications,
            ];
        }

        return $breakdown;
    }

    /**
     * @param  Carbon[]  $buckets
     * @return array<string, mixed>
     */
    private function monthlySeries(string $label, Builder $query, array $buckets): array
    {
        $data = [];
        foreach ($buckets as $month) {
            $data[] = (clone $query)
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->count();
        }

        return ['key' => Str::slug($label), 'label' => $label, 'data' => $data];
    }
}
