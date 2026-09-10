<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ArchiveResource;
use App\Models\Archive;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Policies\OutgoingLetterPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ArchiveController extends Controller
{
    /**
     * Unified archive registry across incoming and outgoing letters.
     * Kepala Sekolah only sees archives of letters visible to them.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Archive::class);

        $user = $request->user();
        $query = Archive::with(['archivable', 'category', 'classificationCode', 'retention', 'archiver']);

        if (! $user->hasRole('admin', 'staf_tu')) {
            $query->where(fn ($q) => $q
                ->whereHasMorph('archivable', IncomingLetter::class, fn ($sq) => $sq
                    ->whereHas('dispositions', fn ($d) => $d->where('to_user_id', $user->id)))
                ->orWhereHasMorph('archivable', OutgoingLetter::class, fn ($sq) => $sq
                    ->whereIn('status', OutgoingLetterPolicy::kepalaVisibleStatuses())));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->whereHasMorph(
                'archivable',
                [IncomingLetter::class, OutgoingLetter::class],
                function ($q, $type) use ($search) {
                    $q->where(fn ($sq) => $sq
                        ->where('subject', 'like', $search)
                        ->orWhere('registration_number', 'like', $search)
                        ->orWhere('letter_number', 'like', $search)
                        ->when($type === IncomingLetter::class,
                            fn ($sq) => $sq->orWhere('sender', 'like', $search)));
                }
            );
        }

        if ($request->filled('type') && in_array($request->input('type'), ['incoming', 'outgoing'], true)) {
            $query->where('archivable_type', $request->input('type') === 'incoming'
                ? IncomingLetter::class
                : OutgoingLetter::class);
        }

        foreach (['category_id', 'classification_code_id', 'retention_id'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->integer($filter));
            }
        }

        if ($request->filled('phase') && in_array($request->input('phase'), ['active', 'inactive', 'expired'], true)) {
            $this->applyPhaseFilter($query, $request->input('phase'));
        }

        $query->orderByDesc('archived_at')->orderByDesc('id');

        return ArchiveResource::collection($query->paginate(15))->response();
    }

    public function show(Archive $archive): JsonResponse
    {
        Gate::authorize('view', $archive);

        $archive->load(['archivable', 'category', 'classificationCode', 'retention', 'archiver']);

        return response()->json([
            'data' => new ArchiveResource($archive),
        ]);
    }

    /**
     * Date-driven phases must filter on both MySQL (production) and
     * SQLite (test suite), whose date arithmetic differs.
     */
    private function applyPhaseFilter(\Illuminate\Database\Eloquent\Builder $query, string $phase): void
    {
        $today = now()->toDateString();

        if ($phase === Archive::PHASE_EXPIRED) {
            $query->whereNotNull('expires_at')->whereDate('expires_at', '<', $today);
            return;
        }

        // Not expired.
        $query->where(fn ($q) => $q
            ->whereNull('expires_at')
            ->orWhereDate('expires_at', '>=', $today));

        $pastActiveWindow = $this->pastActiveWindowExpression();

        if ($phase === Archive::PHASE_INACTIVE) {
            $query->whereNotNull('retention_active_years')->whereRaw($pastActiveWindow);
        } else {
            $query->where(fn ($q) => $q
                ->whereNull('retention_active_years')
                ->orWhereRaw($this->notPastActiveWindowExpression()));
        }
    }

    private function pastActiveWindowExpression(): string
    {
        if (DB::getDriverName() === 'sqlite') {
            return "datetime(archived_at, '+' || retention_active_years || ' years') < datetime('now')";
        }

        return 'archived_at + INTERVAL retention_active_years YEAR < NOW()';
    }

    private function notPastActiveWindowExpression(): string
    {
        if (DB::getDriverName() === 'sqlite') {
            return "datetime(archived_at, '+' || retention_active_years || ' years') >= datetime('now')";
        }

        return 'archived_at + INTERVAL retention_active_years YEAR >= NOW()';
    }
}
