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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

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
            'data' => ['labels' => $labels, 'series' => $series],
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
            'my_pending_signatures' => Signature::where('signer_id', $user->id)
                ->where('status', Signature::STATUS_PENDING)->count(),
            'templates' => [
                'active' => LetterTemplate::where('status', LetterTemplate::STATUS_ACTIVE)->count(),
            ],
            'archives' => $this->archivePhases(),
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
    private function statusCounts(\Illuminate\Database\Eloquent\Builder $query, array $statuses): array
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
     * @param  Carbon[]  $buckets
     * @return array<string, mixed>
     */
    private function monthlySeries(string $label, \Illuminate\Database\Eloquent\Builder $query, array $buckets): array
    {
        $data = [];
        foreach ($buckets as $month) {
            $data[] = (clone $query)
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->count();
        }

        return ['key' => \Illuminate\Support\Str::slug($label), 'label' => $label, 'data' => $data];
    }
}
