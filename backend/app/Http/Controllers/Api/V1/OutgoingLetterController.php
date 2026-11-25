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
use App\Http\Requests\TteOutgoingLetterRequest;
use App\Http\Requests\UpdateOutgoingLetterRequest;
use App\Http\Resources\ArchiveResource;
use App\Http\Resources\OutgoingLetterResource;
use App\LetterNumberingService;
use App\Models\ClassificationCode;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\OutgoingLetterApproval;
use App\Models\OutgoingLetterReview;
use App\Models\QrVerification;
use App\Models\Signature;
use App\Policies\OutgoingLetterPolicy;
use App\Services\ActivityLogger;
use App\Services\ArchiveService;
use App\Services\NotificationService;
use App\Services\OutgoingLetterAttachmentService;
use App\Services\OutgoingLetterDocumentService;
use App\Services\OutgoingLetterHtmlSanitizer;
use App\Services\OutgoingLetterMasterTemplateService;
use App\Services\OutgoingLetterWordDocumentService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OutgoingLetterController extends Controller
{
    public function __construct(private readonly OutgoingLetterHtmlSanitizer $htmlSanitizer) {}

    public function nextNumbers(Request $request, LetterNumberingService $numbering): JsonResponse
    {
        Gate::authorize('create', OutgoingLetter::class);

        $request->validate([
            'classification_code_id' => ['required', 'integer', 'exists:classification_codes,id'],
            'security_classification' => ['sometimes', 'string', 'in:B,T,R,SR'],
        ]);
        $classification = ClassificationCode::findOrFail($request->integer('classification_code_id'));
        $year = (int) now()->format('Y');

        return response()->json(['data' => [
            'registration_number' => $numbering->previewAgenda('outgoing', $year),
            'letter_number' => $numbering->previewOfficialNumber(
                $classification->code,
                $request->input('security_classification', 'B'),
                $year,
                (int) now()->format('n')
            ),
        ]]);
    }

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

    public function store(StoreOutgoingLetterRequest $request, LetterNumberingService $numbering): JsonResponse
    {
        $letter = DB::transaction(function () use ($request, $numbering): OutgoingLetter {
            $agenda = $numbering->nextAgenda('outgoing', (int) now()->format('Y'));
            $record = new OutgoingLetter($request->safe()->only([
                'subject',
                'content',
                'introductory_text',
                'closing_text',
                'priority',
                'classification_code_id',
                'security_classification',
            ]));
            $record->fill($request->safe()->only([
                'recipient_name',
                'recipient_position',
                'recipient_institution',
                'recipient_address',
                'recipient_alignment',
                'attachment_note',
            ]));
            $snapshot = $this->buildSnapshot(
                $request->input('template_id'),
                $request->input('placeholder_values', []),
                $request->input('content')
            );

            $record->forceFill([
                'registration_number' => $agenda['number'],
                'agenda_sequence' => $agenda['sequence'],
                'agenda_year' => $agenda['year'],
                'content' => $snapshot['content'],
                'placeholder_values' => $snapshot['values'],
                'template_id' => $snapshot['template_id'],
                'template_name' => $snapshot['template_name'],
                'template_key' => $snapshot['template_key'],
                'status' => OutgoingLetter::STATUS_DRAFT,
                'created_by' => $request->user()->id,
            ])->save();

            return $record;
        });

        if ($request->hasFile('attachments')) {
            $letter->forceFill(['attachments' => $this->storeAttachments($request->file('attachments'))])->save();
        }

        $letter->refresh();
        $letter->load(['creator', 'template', 'classificationCode']);

        ActivityLogger::log('outgoing-letters.create', $letter, "Draf {$letter->registration_number} dibuat.");

        return response()->json([
            'message' => 'Draf surat keluar dibuat.',
            'data' => new OutgoingLetterResource($letter),
        ], 201);
    }

    public function show(
        OutgoingLetter $outgoing_letter,
        OutgoingLetterMasterTemplateService $masterTemplates
    ): JsonResponse {
        Gate::authorize('view', $outgoing_letter);

        $outgoing_letter->load(['creator', 'template', 'classificationCode', 'archive', 'reviews.reviewer', 'approvals.approver', 'signatures.signer', 'qrVerification', 'signer']);
        $data = (new OutgoingLetterResource($outgoing_letter))->toArray(request());
        $metadata = $outgoing_letter->template?->metadata ?? [];
        $data['document_header_html'] = $masterTemplates->headerHtmlForTemplate(
            $metadata['official_template_key'] ?? $outgoing_letter->template_key,
            $metadata['word_template_path'] ?? null
        );
        $data['document_page_setup'] = $masterTemplates->pageSetupForTemplate(
            $metadata['official_template_key'] ?? $outgoing_letter->template_key,
            $metadata['word_template_path'] ?? null
        );

        return response()->json([
            'data' => $data,
        ]);
    }

    public function update(UpdateOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $updates = $request->safe()->except(['attachments', 'template_id']);
        if ($request->has('template_id')) {
            $snapshot = $this->buildSnapshot(
                $request->input('template_id'),
                $request->input('placeholder_values', []),
                $request->input('content', $outgoing_letter->content)
            );
            $updates['content'] = $snapshot['content'];
            $outgoing_letter->forceFill([
                'placeholder_values' => $snapshot['values'],
                'template_id' => $snapshot['template_id'],
                'template_name' => $snapshot['template_name'],
                'template_key' => $snapshot['template_key'],
            ]);
        } elseif (isset($updates['content']) && $this->isDocumentHtml($updates['content'])) {
            $updates['content'] = $this->htmlSanitizer->sanitize($updates['content']);
        }
        $outgoing_letter->update($updates);
        if ($request->hasFile('attachments')) {
            $outgoing_letter->forceFill([
                'attachments' => [
                    ...($outgoing_letter->attachments ?? []),
                    ...$this->storeAttachments($request->file('attachments')),
                ],
            ])->save();
        }
        $outgoing_letter->load(['creator', 'template', 'classificationCode']);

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
        foreach ($outgoing_letter->attachments ?? [] as $attachment) {
            if (isset($attachment['path'])) {
                Storage::disk('local')->delete($attachment['path']);
            }
        }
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
        $outgoing_letter->load(['creator', 'template', 'classificationCode']);

        ActivityLogger::log('outgoing-letters.submit', $outgoing_letter, "Draf {$outgoing_letter->registration_number} diajukan untuk telaah.");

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
        if ($decision === OutgoingLetterReview::DECISION_APPROVE) {
            NotificationService::sendToRole(
                'kepala_sekolah',
                'outgoing.needs_approval',
                'Surat keluar siap disetujui',
                "Surat {$outgoing_letter->registration_number} menunggu persetujuan.",
                $outgoing_letter,
            );
        } else {
            NotificationService::sendToUser(
                $outgoing_letter->creator,
                'outgoing.returned',
                'Surat dikembalikan untuk diperbaiki',
                "Surat {$outgoing_letter->registration_number} memerlukan revisi.",
                $outgoing_letter,
            );
        }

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
        NotificationService::sendToUser(
            $outgoing_letter->creator,
            'outgoing.approved',
            'Surat keluar disetujui',
            "Surat {$outgoing_letter->registration_number} disetujui dan dapat dilanjutkan.",
            $outgoing_letter,
        );
        NotificationService::sendToUser(
            $outgoing_letter->creator,
            'outgoing.ready_signing',
            'Surat siap ditandatangani',
            "Surat {$outgoing_letter->registration_number} menunggu TTE Kepala Sekolah.",
            $outgoing_letter,
        );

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
        NotificationService::sendToUser(
            $outgoing_letter->creator,
            'outgoing.returned',
            'Surat dikembalikan untuk diperbaiki',
            "Surat {$outgoing_letter->registration_number} dikembalikan dengan catatan revisi.",
            $outgoing_letter,
        );

        return response()->json([
            'message' => 'Surat ditolak dan dikembalikan untuk revisi.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /** Approve and electronically sign in one password-confirmed action. */
    public function tte(TteOutgoingLetterRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        if (! Hash::check($request->string('password')->toString(), $request->user()->password)) {
            return response()->json([
                'message' => 'Kata sandi akun tidak sesuai.',
                'errors' => ['password' => ['Kata sandi akun tidak sesuai.']],
            ], 422);
        }

        $signatureType = $request->string('signature_type')->toString();
        if ($signatureType === 'electronic' && ! $request->user()->hasSignature()) {
            return response()->json([
                'message' => 'Unggah tanda tangan pada profil sebelum menandatangani surat.',
                'errors' => ['signature_image' => ['Tanda tangan akun wajib tersedia.']],
            ], 422);
        }

        if ($signatureType === 'wet') {
            DB::transaction(function () use ($outgoing_letter, $request): void {
                if (! $outgoing_letter->approvals()->where('decision', OutgoingLetterApproval::DECISION_APPROVED)->exists()) {
                    $approval = new OutgoingLetterApproval;
                    $approval->forceFill([
                        'outgoing_letter_id' => $outgoing_letter->id,
                        'approver_id' => $request->user()->id,
                        'decision' => OutgoingLetterApproval::DECISION_APPROVED,
                    ])->save();
                }

                $approvedAt = now();
                $outgoing_letter->forceFill([
                    'status' => OutgoingLetter::STATUS_APPROVED,
                    'signature_type' => 'wet',
                    'approved_by' => $outgoing_letter->approved_by ?? $request->user()->id,
                    'approved_at' => $outgoing_letter->approved_at ?? $approvedAt,
                    'signed_by' => $request->user()->id,
                ])->save();
            });

            $outgoing_letter->load(['creator', 'template', 'approvals.approver']);
            ActivityLogger::log('outgoing-letters.approve-wet-signing', $outgoing_letter, "Surat {$outgoing_letter->registration_number} disetujui untuk tanda tangan basah.");
            NotificationService::sendToRole(
                'staf_tu',
                'outgoing.needs_wet_signature',
                'Surat menunggu tanda tangan basah',
                "Surat {$outgoing_letter->registration_number} perlu ditandatangani secara basah dan diunggah sebagai PDF.",
                $outgoing_letter,
            );

            return response()->json([
                'message' => 'Surat disetujui. Staf TU dapat mengunggah hasil tanda tangan basah dalam PDF.',
                'data' => new OutgoingLetterResource($outgoing_letter),
            ]);
        }

        try {
            DB::transaction(function () use ($outgoing_letter, $request): void {
                $outgoing_letter->loadMissing(['classificationCode', 'reviews', 'template']);
                if ($outgoing_letter->classification_code_id === null) {
                    abort(422, 'Pilih klasifikasi arsip sebelum menyelesaikan TTE.');
                }

                $signedAt = now();
                if (! $outgoing_letter->approvals()->where('decision', OutgoingLetterApproval::DECISION_APPROVED)->exists()) {
                    $approval = new OutgoingLetterApproval;
                    $approval->forceFill([
                        'outgoing_letter_id' => $outgoing_letter->id,
                        'approver_id' => $request->user()->id,
                        'decision' => OutgoingLetterApproval::DECISION_APPROVED,
                    ])->save();
                }

                $updates = [
                    'status' => OutgoingLetter::STATUS_SIGNED,
                    'signature_type' => 'electronic',
                    'signed_at' => $signedAt,
                    'signed_by' => $request->user()->id,
                ];
                if ($outgoing_letter->approved_by === null) {
                    $updates['approved_by'] = $request->user()->id;
                }
                if ($outgoing_letter->approved_at === null) {
                    $updates['approved_at'] = $signedAt;
                }
                $outgoing_letter->forceFill($updates)->save();
            });
        } catch (QueryException $e) {
            return response()->json(['message' => 'Surat gagal diterbitkan dan diarsipkan (kemungkinan nomor duplikat).'], 422);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $outgoing_letter->load(['creator', 'template', 'classificationCode', 'signer', 'approvals.approver']);
        ActivityLogger::log('outgoing-letters.tte', $outgoing_letter, "Surat {$outgoing_letter->registration_number} ditandatangani secara elektronik.");
        NotificationService::sendToRole(
            'staf_tu',
            'outgoing.ready_issue',
            'Surat siap diterbitkan',
            "Surat {$outgoing_letter->registration_number} telah ditandatangani dan menunggu penerbitan serta pengarsipan oleh Staf TU.",
            $outgoing_letter,
            $request->user()->id,
        );

        return response()->json([
            'message' => 'TTE selesai. Surat menunggu penerbitan dan pengarsipan oleh Staf TU.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    /**
     * Issue a signed letter, activate its QR verification, and persist its final PDF.
     */
    public function issue(
        IssueOutgoingLetterRequest $request,
        OutgoingLetter $outgoing_letter,
        OutgoingLetterDocumentService $documents,
        LetterNumberingService $numbering
    ): JsonResponse {
        try {
            DB::transaction(function () use ($outgoing_letter, $documents, $numbering): void {
                $outgoing_letter->loadMissing('classificationCode');
                if ($outgoing_letter->classification_code_id === null) {
                    abort(422, 'Pilih klasifikasi arsip sebelum menerbitkan surat.');
                }
                if ($outgoing_letter->signature_type === 'wet'
                    && ($outgoing_letter->signed_file_path === null || ! Storage::exists($outgoing_letter->signed_file_path))) {
                    abort(422, 'Unggah PDF bertanda tangan basah sebelum menerbitkan surat.');
                }
                $issuedAt = now();
                $outgoing_letter->forceFill([
                    'classification_code_snapshot' => $outgoing_letter->classificationCode->code,
                ])->save();
                $officialNumber = $numbering->nextOfficialNumber($outgoing_letter, (int) $issuedAt->format('Y'), (int) $issuedAt->format('n'));
                $outgoing_letter->forceFill([
                    'letter_number' => $officialNumber['number'],
                    'official_sequence' => $officialNumber['sequence'],
                    'official_year' => $officialNumber['year'],
                    'status' => OutgoingLetter::STATUS_ISSUED,
                    'issued_at' => $issuedAt,
                ])->save();

                if ($outgoing_letter->signature_type !== 'wet') {
                    QrVerification::ensureFor($outgoing_letter->id)
                        ->forceFill(['is_active' => true, 'activated_at' => $issuedAt])
                        ->save();

                    $outgoing_letter->load(['qrVerification', 'approvals.approver']);
                    $documents->ensureStored($outgoing_letter);
                }
            });
        } catch (QueryException $e) {
            return response()->json(['message' => 'Surat gagal diterbitkan (kemungkinan nomor duplikat).'], 422);
        }

        $outgoing_letter->load(['creator', 'template', 'classificationCode', 'qrVerification']);

        ActivityLogger::log('outgoing-letters.issue', $outgoing_letter, "Surat {$outgoing_letter->registration_number} diterbitkan.");
        NotificationService::sendToUser(
            $outgoing_letter->creator,
            'outgoing.issued',
            'Surat selesai dan masuk arsip',
            "Surat {$outgoing_letter->registration_number} telah diterbitkan dan masuk arsip.",
            $outgoing_letter,
        );

        return response()->json([
            'message' => 'Surat diterbitkan dengan nomor resmi.',
            'data' => new OutgoingLetterResource($outgoing_letter),
        ]);
    }

    public function uploadSignedDocument(Request $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('uploadSignedDocument', $outgoing_letter);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
        ]);

        /** @var UploadedFile $file */
        $file = $validated['file'];
        $path = $file->store('outgoing-letters/signed');
        $cleanName = mb_substr(preg_replace('/[\r\n"]+/', '', basename($file->getClientOriginalName())), 0, 255);

        if ($outgoing_letter->signed_file_path) {
            Storage::delete($outgoing_letter->signed_file_path);
        }
        $outgoing_letter->forceFill([
            'signed_file_path' => $path,
            'signed_file_name' => $cleanName,
            'signed_file_mime' => $file->getMimeType(),
            'signed_file_size' => $file->getSize(),
            'status' => OutgoingLetter::STATUS_SIGNED,
            'signed_at' => now(),
        ])->save();

        ActivityLogger::log('outgoing-letters.signing', $outgoing_letter, "Dokumen bertanda tangan {$outgoing_letter->registration_number} diunggah.");
        NotificationService::sendToUser(
            $outgoing_letter->creator,
            'outgoing.signed',
            'Surat siap diterbitkan',
            "Dokumen bertanda tangan {$outgoing_letter->registration_number} siap diterbitkan.",
            $outgoing_letter,
        );

        return response()->json([
            'message' => 'Dokumen bertanda tangan diunggah.',
            'data' => new OutgoingLetterResource($outgoing_letter->load(['creator', 'template'])),
        ]);
    }

    public function downloadSignedDocument(OutgoingLetter $outgoing_letter): StreamedResponse|JsonResponse
    {
        Gate::authorize('view', $outgoing_letter);

        if ($outgoing_letter->signed_file_path === null || ! Storage::exists($outgoing_letter->signed_file_path)) {
            return response()->json(['message' => 'Dokumen bertanda tangan tidak ditemukan.'], 404);
        }

        return Storage::download($outgoing_letter->signed_file_path, $outgoing_letter->signed_file_name);
    }

    public function finalDocument(
        Request $request,
        OutgoingLetter $outgoing_letter,
        OutgoingLetterDocumentService $documents,
        OutgoingLetterAttachmentService $attachments
    ): StreamedResponse|JsonResponse {
        Gate::authorize('view', $outgoing_letter);

        abort_unless(in_array($outgoing_letter->status, [
            OutgoingLetter::STATUS_ISSUED,
            OutgoingLetter::STATUS_ARCHIVED,
        ], true), 404);

        if ($outgoing_letter->signature_type === 'wet') {
            abort_unless($outgoing_letter->signed_file_path !== null
                && Storage::exists($outgoing_letter->signed_file_path), 404);
            $disposition = $request->boolean('download') ? 'attachment' : 'inline';
            $pdf = $attachments->appendToPdf(
                Storage::get($outgoing_letter->signed_file_path),
                $outgoing_letter->attachments ?? [],
            );

            return response()->stream(fn () => print $pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => $disposition.'; filename="'.$outgoing_letter->signed_file_name.'"',
            ]);
        }

        $qr = QrVerification::ensureFor($outgoing_letter->id);
        if (! $qr->is_active) {
            $qr->forceFill(['is_active' => true, 'activated_at' => now()])->save();
        }

        $outgoing_letter->load(['qrVerification', 'approvals.approver']);
        $path = $documents->ensureStored($outgoing_letter);
        $filename = $documents->filename($outgoing_letter);

        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response()->stream(function () use ($path): void {
            $stream = Storage::disk('local')->readStream($path);
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    public function finalWordDocument(
        OutgoingLetter $outgoing_letter,
        OutgoingLetterWordDocumentService $documents
    ): StreamedResponse {
        Gate::authorize('view', $outgoing_letter);
        abort_unless(in_array($outgoing_letter->status, [
            OutgoingLetter::STATUS_ISSUED,
            OutgoingLetter::STATUS_ARCHIVED,
        ], true), 404);

        $qr = QrVerification::ensureFor($outgoing_letter->id);
        if (! $qr->is_active) {
            $qr->forceFill(['is_active' => true, 'activated_at' => now()])->save();
        }

        $outgoing_letter->load(['qrVerification', 'signer']);

        return response()->streamDownload(
            fn () => print $documents->generate($outgoing_letter),
            $documents->filename($outgoing_letter),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    public function wordPreview(
        Request $request,
        OutgoingLetterWordDocumentService $documents,
        OutgoingLetterMasterTemplateService $masterTemplates
    ): StreamedResponse {
        Gate::authorize('create', OutgoingLetter::class);
        $validated = $request->validate([
            'template_id' => [
                'required',
                'integer',
                Rule::exists('letter_templates', 'id')
                    ->where('status', LetterTemplate::STATUS_ACTIVE),
            ],
            'classification_code_id' => ['required', 'integer', 'exists:classification_codes,id'],
            'subject' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:100000'],
        ]);
        $template = LetterTemplate::findOrFail($validated['template_id']);
        $templateKey = $masterTemplates->keyForTemplate(
            $template->metadata['official_template_key'] ?? null,
            $template->metadata['word_template_path'] ?? null
        );
        abort_unless($masterTemplates->isMasterDocument($templateKey), 422, 'Template ini tidak memiliki master Word resmi.');
        $letter = new OutgoingLetter([
            'registration_number' => 'PRATINJAU',
            'classification_code_id' => $validated['classification_code_id'],
            'subject' => $validated['subject'],
            'content' => $this->htmlSanitizer->sanitize($validated['content']),
            'issued_at' => now(),
        ]);
        $letter->forceFill([
            'template_id' => $template->id,
            'template_name' => $template->name,
            'template_key' => $templateKey,
        ]);
        $letter->setRelation('signer', null);

        return response()->streamDownload(
            fn () => print $documents->generate($letter),
            'pratinjau-surat-keluar.docx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        );
    }

    /**
     * Start an internal-signature round: sequential signers sign
     * in order, parallel signers sign in any order.
     */
    public function initiateSigning(InitiateSigningRequest $request, OutgoingLetter $outgoing_letter): JsonResponse
    {
        $validated = $request->validated();
        $mode = $validated['mode'];

        try {
            DB::transaction(function () use ($validated, $mode, $outgoing_letter): void {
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
        } catch (QueryException $e) {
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
     * QR payload for an issued or archived letter.
     */
    public function qr(OutgoingLetter $outgoing_letter): JsonResponse
    {
        Gate::authorize('view', $outgoing_letter);

        if ($outgoing_letter->signature_type === 'wet') {
            return response()->json(['message' => 'Surat bertanda tangan basah tidak menggunakan QR tanda tangan elektronik.'], 404);
        }

        // QR becomes available after the letter is officially issued.
        if (! in_array($outgoing_letter->status, [
            OutgoingLetter::STATUS_ISSUED,
            OutgoingLetter::STATUS_ARCHIVED,
        ], true)) {
            return response()->json(['message' => 'QR verifikasi belum tersedia untuk status surat ini.'], 404);
        }

        $qr = QrVerification::ensureFor($outgoing_letter->id);
        if (! $qr->is_active) {
            $qr->forceFill([
                'is_active' => true,
                'activated_at' => now(),
            ])->save();
        }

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
        } catch (QueryException $e) {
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
     * Build the content snapshot from the selected template and optional
     * operator-written continuation.
     *
     * @param  array<string, mixed>|null  $values
     * @return array{content: string, values: array|null, template_id: int|null, template_name: string|null, template_key: string|null}
     */
    private function buildSnapshot(mixed $templateId, mixed $values, mixed $content): array
    {
        if ($templateId === null) {
            $content = is_string($content) && $this->isDocumentHtml($content)
                ? $this->htmlSanitizer->sanitize($content)
                : (string) $content;

            return [
                'content' => $content,
                'values' => null,
                'template_id' => null,
                'template_name' => null,
                'template_key' => null,
            ];
        }

        $template = LetterTemplate::findOrFail($templateId);
        $values = is_array($values) ? $values : [];

        if (is_string($content) && $this->isDocumentHtml($content)) {
            return [
                'content' => $this->htmlSanitizer->sanitize($content),
                'values' => $values === [] ? null : $values,
                'template_id' => $template->id,
                'template_name' => $template->name,
                'template_key' => $template->metadata['official_template_key'] ?? null,
            ];
        }

        $rendered = preg_replace_callback(
            '/\{\{\s*([a-zA-Z_][a-zA-Z0-9_]*)\s*\}\}/',
            fn ($matches) => array_key_exists($matches[1], $values) && $values[$matches[1]] !== null
                ? (string) $values[$matches[1]]
                : $matches[0],
            $template->body
        );

        $additionalContent = trim((string) $content);
        $finalContent = trim((string) $rendered);
        if ($additionalContent !== '') {
            $finalContent .= ($finalContent === '' ? '' : "\n\n").$additionalContent;
        }

        return [
            'content' => $finalContent,
            'values' => $values === [] ? null : $values,
            'template_id' => $template->id,
            'template_name' => $template->name,
            'template_key' => $template->metadata['official_template_key'] ?? null,
        ];
    }

    private function isDocumentHtml(string $content): bool
    {
        return preg_match('/<\s*(?:p|br|div|table|ol|ul|h[1-6])\b/i', $content) === 1;
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string, size: int}>
     */
    private function storeAttachments(array $files): array
    {
        return array_map(function (UploadedFile $file): array {
            $path = $file->store('outgoing-letters/attachments', 'local');
            if ($path === false) {
                throw new RuntimeException('Lampiran tidak dapat disimpan.');
            }

            return [
                'path' => $path,
                'name' => mb_substr(preg_replace('/[\r\n"]+/', '', basename($file->getClientOriginalName())), 0, 255),
                'mime' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ];
        }, $files);
    }
}
