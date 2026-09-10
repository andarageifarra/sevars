<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewOutgoingLetterRequest;
use App\Http\Requests\StoreOutgoingLetterRequest;
use App\Http\Requests\UpdateOutgoingLetterRequest;
use App\Http\Resources\OutgoingLetterResource;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterReview;
use App\Policies\OutgoingLetterPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class OutgoingLetterController extends Controller
{
    /**
     * Paginated registry. Kepala Sekolah only sees post-review letters.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', OutgoingLetter::class);

        $query = OutgoingLetter::with(['creator', 'template'])->withCount('reviews');

        if (! $request->user()->hasRole('admin', 'staf_tu')) {
            $query->whereIn('status', OutgoingLetterPolicy::kepalaVisibleStatuses());
        }

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('registration_number', 'like', $search)
                ->orWhere('letter_number', 'like', $search)
                ->orWhere('subject', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->string('priority')->toString());
        }

        $sortable = ['created_at', 'updated_at'];
        $sortBy = in_array($request->input('sort_by'), $sortable, true)
            ? $request->input('sort_by')
            : 'created_at';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        return OutgoingLetterResource::collection($query->paginate(15))->response();
    }

    public function store(StoreOutgoingLetterRequest $request): JsonResponse
    {
        $letter = new OutgoingLetter($request->safe()->only([
            'registration_number', 'subject', 'content', 'priority',
        ]));

        $snapshot = $this->buildSnapshot(
            $request->input('template_id'),
            $request->input('placeholder_values', []),
            $request->input('content')
        );

        // Snapshot and audit fields are system-managed, never mass-assigned.
        $letter->forceFill([
            'content' => $snapshot['content'],
            'placeholder_values' => $snapshot['values'],
            'template_id' => $snapshot['template_id'],
            'template_name' => $snapshot['template_name'],
            'status' => OutgoingLetter::STATUS_DRAFT,
            'created_by' => $request->user()->id,
        ])->save();

        $letter->refresh();
        $letter->load(['creator', 'template']);

        return response()->json([
            'message' => 'Draf surat keluar dibuat.',
            'data' => new OutgoingLetterResource($letter),
        ], 201);
    }

    public function show(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('view', $outgoing_letter);

        $outgoing_letter->load(['creator', 'template', 'reviews.reviewer']);

        return response()->json([
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    public function update(UpdateOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $outgoing_letter->update($request->validated());
        $outgoing_letter->load(['creator', 'template']);

        return response()->json([
            'message' => 'Draf surat keluar diperbarui.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    public function destroy(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('delete', $outgoing_letter);
        $outgoing_letter->delete();

        return response()->json([
            'message' => 'Surat keluar dihapus.',
        ]);
    }

    /**
     * Draft (or revised rejection) → review queue.
     */
    public function submit(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('submit', $outgoing_letter);

        $outgoing_letter->forceFill(['status' => OutgoingLetter::STATUS_IN_REVIEW])->save();
        $outgoing_letter->load(['creator', 'template']);

        return response()->json([
            'message' => 'Surat diajukan untuk telaah.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Peer review. Approve → reviewed (ready for Kepala Sekolah in
     * Phase 7); reject → rejected with a mandatory note.
     */
    public function review(ReviewOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $review = new OutgoingLetterReview($request->only(['decision', 'note']));
        $review->forceFill([
            'outgoing_letter_id' => $outgoing_letter->id,
            'reviewer_id' => $request->user()->id,
        ])->save();

        $outgoing_letter->forceFill([
            'status' => $request->input('decision') === OutgoingLetterReview::DECISION_APPROVE
                ? OutgoingLetter::STATUS_REVIEWED
                : OutgoingLetter::STATUS_REJECTED,
        ])->save();

        $outgoing_letter->load(['creator', 'template', 'reviews.reviewer']);

        return response()->json([
            'message' => 'Telaah dicatat.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Build the content snapshot. Provided placeholder values are
     * substituted; unknown placeholders are left untouched.
     *
     * @param  array<string, mixed>|null  $values
     * @return array{content: string, values: array|null, template_id: int|null, template_name: string|null}
     */
    private function buildSnapshot(mixed $templateId, mixed $values, mixed $content): array
    {
        if ($templateId === null) {
            return [
                'content' => (string) $content,
                'values' => null,
                'template_id' => null,
                'template_name' => null,
            ];
        }

        $template = LetterTemplate::findOrFail($templateId);
        $values = is_array($values) ? $values : [];

        $rendered = preg_replace_callback(
            '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/',
            fn ($matches) => array_key_exists($matches[1], $values) && $values[$matches[1]] !== null
                ? (string) $values[$matches[1]]
                : $matches[0],
            $template->body
        );

        // An explicit content override still snapshots — the template is
        // recorded as the source but never linked live.
        return [
            'content' => $content !== null && $content !== '' ? (string) $content : $rendered,
            'values' => $values === [] ? null : $values,
            'template_id' => $template->id,
            'template_name' => $template->name,
        ];
    }
}
