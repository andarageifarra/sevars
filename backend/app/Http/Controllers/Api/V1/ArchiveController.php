<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ArchiveResource;
use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\IncomingLetter;
use App\Models\OutgoingLetter;
use App\Policies\OutgoingLetterPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
                    ->whereHas('dispositions', fn ($d) => $d
                        ->where('to_user_id', $user->id)
                        ->orWhere('from_user_id', $user->id)))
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

        if ($request->filled('year')) {
            $year = $request->integer('year');
            $query->where(fn ($q) => $q
                ->whereHasMorph('archivable', IncomingLetter::class, fn ($sq) => $sq
                    ->where(fn ($yearQuery) => $yearQuery
                        ->where('agenda_year', $year)
                        ->orWhere(fn ($legacyQuery) => $legacyQuery
                            ->whereNull('agenda_year')
                            ->whereYear('letter_date', $year))))
                ->orWhereHasMorph('archivable', OutgoingLetter::class, fn ($sq) => $sq
                    ->where(fn ($yearQuery) => $yearQuery
                        ->where('official_year', $year)
                        ->orWhere(fn ($legacyQuery) => $legacyQuery
                            ->whereNull('official_year')
                            ->whereYear('issued_at', $year)))));
        }

        if ($request->filled('type') && in_array($request->input('type'), ['incoming', 'outgoing'], true)) {
            $query->where('archivable_type', $request->input('type') === 'incoming'
                ? IncomingLetter::class
                : OutgoingLetter::class);
        }

        if ($request->filled('category_id')) {
            $category = Category::query()->findOrFail($request->integer('category_id'));
            $query->whereIn('category_id', $category->descendantIds());
        }

        if ($request->filled('retention_id')) {
            $query->where('retention_id', $request->integer('retention_id'));
        }

        if ($request->filled('classification_code_id')) {
            $classification = ClassificationCode::query()->findOrFail($request->integer('classification_code_id'));
            $query->whereIn('classification_code_id', $classification->descendantIds());
        }

        if ($request->filled('phase') && in_array($request->input('phase'), ['active', 'inactive', 'expired'], true)) {
            $query->phase($request->input('phase'));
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
}
