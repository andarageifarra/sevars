<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveOutgoingLetterRequest;
use App\Http\Requests\ArchiveLetterRequest;
use App\Http\Requests\InitiateSigningRequest;
use App\Http\Requests\IssueOutgoingLetterRequest;
use App\Http\Requests\RejectOutgoingLetterRequest;
use App\Http\Requests\ReviewOutgoingLetterRequest;
use App\Http\Requests\StoreOutgoingLetterRequest;
use App\Http\Requests\UpdateOutgoingLetterRequest;
use App\Http\Resources\ArchiveResource;
use App\Http\Resources\OutgoingLetterResource;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterApproval;
use App\Models\OutgoingLetterReview;
use App\Models\QrVerification;
use App\Models\Signature;
use App\Policies\OutgoingLetterPolicy;
use App\Services\ArchiveService;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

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

        ActivityLogger::log('outgoing-letters.create', $letter, "Draf {$letter->registration_number} dibuat.");

        return response()->json([
            'message' => 'Draf surat keluar dibuat.',
            'data' => new OutgoingLetterResource($letter),
        ], 201);
    }

    public function show(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('view', $outgoing_letter);

        $outgoing_letter->load(['creator', 'template', 'archive', 'reviews.reviewer', 'approvals.approver', 'signatures.signer', 'qrVerification']);

        return response()->json([
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    public function update(UpdateOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $outgoing_letter->update($request->validated());
        $outgoing_letter->load(['creator', 'template']);

        ActivityLogger::log('outgoing-letters.update', $outgoing_letter, "Draf {$outgoing_letter->registration_number} diperbarui.");

        return response()->json([
            'message' => 'Draf surat keluar diperbarui.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    public function destroy(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('delete', $outgoing_letter);
        ActivityLogger::log('outgoing-letters.delete', $outgoing_letter, "Draf {$outgoing_letter->registration_number} dihapus.");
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

        ActivityLogger::log('outgoing-letters.submit', $outgoing_letter, "Draf {$outgoing_letter->registration_number} diajukan untuk telaah.");

        return response()->json([
            'message' => 'Surat diajukan untuk telaah.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Peer review. Approve → reviewed (ready for Kepala Sekolah in
     * Phase 7); reject → rejected with a mandatory note.
     */    public function review(ReviewOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $validated = $request->validated();

        $decision = $validated['decision'] ?? null;

        DB::transaction(function () use ($request, $outgoing_letter, $decision): void {
            $review = new OutgoingLetterReview($request->safe()->only(['decision', 'note']));
            $review->forceFill([
                'outgoing_letter_id' => $outgoing_letter->id,
                'reviewer_id' => $request->user()->id,
            ])->save();

            $outgoing_letter->forceFill([
                'status' => $decision === OutgoingLetterReview::DECISION_APPROVE
                    ? OutgoingLetter::STATUS_REVIEWED
                    : OutgoingLetter::STATUS_REJECTED,
            ])->save();
        });

        $outgoing_letter->load(['creator', 'template', 'reviews.reviewer']);

        ActivityLogger::log('outgoing-letters.review', $outgoing_letter, "Telaah {$decision} dicatat.");

        return response()->json([
            'message' => 'Telaah dicatat.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Final approval by Kepala Sekolah. Reviewed → approved.
     */
    public function approve(ApproveOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        DB::transaction(function () use ($request, $outgoing_letter): void {
            $approval = new OutgoingLetterApproval($request->safe()->only('note'));
            $approval->forceFill([
                'outgoing_letter_id' => $outgoing_letter->id,
                'approver_id' => $request->user()->id,
                'decision' => OutgoingLetterApproval::DECISION_APPROVED,
            ])->save();

            $outgoing_letter->forceFill([
                'status' => OutgoingLetter::STATUS_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ])->save();
        });

        $outgoing_letter->load(['creator', 'template', 'reviews.reviewer', 'approvals.approver']);

        ActivityLogger::log('outgoing-letters.approve', $outgoing_letter, "Surat {$outgoing_letter->registration_number} disetujui Kepala Sekolah.");

        return response()->json([
            'message' => 'Surat disetujui Kepala Sekolah.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Rejection by Kepala Sekolah with a mandatory reason.
     */
    public function reject(RejectOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        DB::transaction(function () use ($request, $outgoing_letter): void {
            $approval = new OutgoingLetterApproval($request->safe()->only('note'));
            $approval->forceFill([
                'outgoing_letter_id' => $outgoing_letter->id,
                'approver_id' => $request->user()->id,
                'decision' => OutgoingLetterApproval::DECISION_REJECTED,
            ])->save();

            $outgoing_letter->forceFill(['status' => OutgoingLetter::STATUS_REJECTED])->save();
        });
        $outgoing_letter->load(['creator', 'template', 'reviews.reviewer', 'approvals.approver']);

        ActivityLogger::log('outgoing-letters.reject', $outgoing_letter, "Surat {$outgoing_letter->registration_number} ditolak Kepala Sekolah.");

        return response()->json([
            'message' => 'Surat ditolak dan dikembalikan untuk revisi.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Issue an approved letter: assign the official letter number and
     * prepare its (initially inactive) QR verification record.
     */
    public function issue(IssueOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        try {
            DB::transaction(function () use ($request, $outgoing_letter): void {
                $outgoing_letter->forceFill([
                    'letter_number' => $request->string('letter_number')->toString(),
                    'status' => OutgoingLetter::STATUS_ISSUED,
                    'issued_at' => now(),
                ])->save();

                QrVerification::ensureFor($outgoing_letter->id);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['message' => 'Surat gagal diterbitkan (kemungkinan nomor duplikat).'], 422);
        }

        $outgoing_letter->load(['creator', 'template', 'qrVerification']);

        ActivityLogger::log('outgoing-letters.issue', $outgoing_letter, "Surat {$outgoing_letter->registration_number} diterbitkan.");

        return response()->json([
            'message' => 'Surat diterbitkan dengan nomor resmi.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Start an Internal Signature (Demo) round: sequential signers sign
     * in order, parallel signers sign in any order.
     */
    public function initiateSigning(InitiateSigningRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $validated = $request->validated();
        $mode = $validated['mode'];

        try {
            DB::transaction(function () use ($validated, $mode, $request, $outgoing_letter): void {
                foreach ($validated['signers'] as $entry) {
                    $signature = new Signature;
                    $signature->forceFill([
                        'outgoing_letter_id' => $outgoing_letter->id,
                        'signer_id' => $entry['user_id'],
                        'mode' => $mode,
                        'sign_order' => $mode === Signature::MODE_SEQUENTIAL ? (int) $entry['order'] : 1,
                        'status' => Signature::STATUS_PENDING,
                    ])->save();
                }

                $outgoing_letter->forceFill(['signing_mode' => $mode])->save();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['message' => 'Putaran tanda tangan gagal dimulai (kemungkinan penandatangan duplikat).'], 422);
        }
        $outgoing_letter->load(['creator', 'template', 'signatures.signer']);

        ActivityLogger::log('outgoing-letters.signing', $outgoing_letter, "Putaran tanda tangan {$mode} dimulai.");

        return response()->json([
            'message' => 'Putaran tanda tangan internal dimulai.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ], 201);
    }

    /**
     * QR payload for a letter. The code only verifies once the letter
     * is fully signed (is_active).
     */
    public function qr(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('view', $outgoing_letter);

        // QR only exists from issuance onward; avoid creating/leaking codes for drafts.
        if (! in_array($outgoing_letter->status, [
            OutgoingLetter::STATUS_ISSUED,
            OutgoingLetter::STATUS_SIGNED,
            OutgoingLetter::STATUS_ARCHIVED,
        ], true)) {
            return response()->json(['message' => 'QR verifikasi belum tersedia untuk status surat ini.'], 404);
        }

        $qr = QrVerification::ensureFor($outgoing_letter->id);

        $url = rtrim(config('app.frontend_url', config('app.url')), '/').'/verifikasi/'.$qr->code;

        return response()->json([
            'data' => [
                'code' => $qr->code,
                'url' => $url,
                'is_active' => $qr->is_active,
                'activated_at' => $qr->activated_at?->toIso8601String(),
                'svg' => (string) QrCode::size(220)->margin(1)->generate($url),
            ],
        ]);
    }

    /**
     * Terminal transition into the archive with optional
     * classification and retention scheduling.
     */
    public function archive(ArchiveLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        if ($outgoing_letter->archive()->exists()) {
            return response()->json(['message' => 'Surat sudah diarsipkan.'], 422);
        }

        try {
            $archive = DB::transaction(function () use ($request, $outgoing_letter) {
                $archive = ArchiveService::archive($outgoing_letter, $request->user()->id, $request->validated());
                $outgoing_letter->forceFill(['status' => OutgoingLetter::STATUS_ARCHIVED])->save();

                return $archive;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['message' => 'Surat sudah diarsipkan.'], 422);
        }

        $archive->load(['category', 'classificationCode', 'retention', 'archiver']);

        ActivityLogger::log('outgoing-letters.archive', $outgoing_letter, "Surat {$outgoing_letter->registration_number} diarsipkan.");

        return response()->json([
            'message' => 'Surat keluar diarsipkan.',
            'data' => new ArchiveResource($archive),
        ], 201);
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
