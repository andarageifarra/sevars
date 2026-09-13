<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ArchiveLetterRequest;
use App\Http\Requests\StoreIncomingLetterRequest;
use App\Http\Requests\UpdateIncomingLetterRequest;
use App\Http\Resources\ArchiveResource;
use App\Http\Resources\IncomingLetterResource;
use App\Models\IncomingLetter;
use App\Services\ArchiveService;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncomingLetterController extends Controller
{
    /**
     * Paginated registry. Kepala Sekolah only sees letters carrying
     * a disposition addressed to them.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', IncomingLetter::class);

        $query = IncomingLetter::with('creator')->withCount('dispositions');

        if (! $request->user()->hasRole('admin', 'staf_tu')) {
            $query->whereHas('dispositions', fn ($q) => $q->where('to_user_id', $request->user()->id));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('registration_number', 'like', $search)
                ->orWhere('letter_number', 'like', $search)
                ->orWhere('sender', 'like', $search)
                ->orWhere('subject', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('priority')) {
            $query->where('priority', $request->string('priority')->toString());
        }

        $sortable = ['received_date', 'letter_date', 'created_at'];
        $sortBy = in_array($request->input('sort_by'), $sortable, true)
            ? $request->input('sort_by')
            : 'received_date';
        $sortDir = $request->input('sort_dir') === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        return IncomingLetterResource::collection($query->paginate(15))->response();
    }

    public function store(StoreIncomingLetterRequest $request): JsonResponse
    {
        $letter = new IncomingLetter($request->safe()->except('file'));

        // Authorship is system-managed, never mass-assigned.
        $letter->forceFill(['created_by' => $request->user()->id])->save();

        // File metadata is system-managed, never mass-assigned.
        if ($request->hasFile('file')) {
            $letter->forceFill($this->storeFile($request->file('file')))->save();
        }

        // Refresh so DB defaults (status) are reflected in the response.
        $letter->refresh();
        $letter->load('creator');

        ActivityLogger::log('incoming-letters.create', $letter, "Surat masuk {$letter->registration_number} dicatat.");

        return response()->json([
            'message' => 'Surat masuk dicatat.',
            'data' => new IncomingLetterResource($letter),
        ], 201);
    }

    public function show(IncomingLetter $incoming_letter): JsonResponse
    {
        Gate::authorize('view', $incoming_letter);

        $incoming_letter->load(['creator', 'archive', 'dispositions.fromUser', 'dispositions.toUser']);

        return response()->json([
            'data' => new IncomingLetterResource($incoming_letter),
        ]);
    }

    public function update(UpdateIncomingLetterRequest $request, IncomingLetter $incoming_letter): JsonResponse
    {
        $incoming_letter->update($request->safe()->except(['file', 'remove_file']));

        if ($request->hasFile('file')) {
            $this->deleteFile($incoming_letter);
            $incoming_letter->forceFill($this->storeFile($request->file('file')))->save();
        } elseif ($request->boolean('remove_file')) {
            $this->deleteFile($incoming_letter);
            $incoming_letter->forceFill([
                'file_path' => null,
                'file_name' => null,
                'file_mime' => null,
                'file_size' => null,
            ])->save();
        }

        $incoming_letter->load('creator');

        ActivityLogger::log('incoming-letters.update', $incoming_letter, "Surat masuk {$incoming_letter->registration_number} diperbarui.");

        return response()->json([
            'message' => 'Surat masuk diperbarui.',
            'data' => new IncomingLetterResource($incoming_letter),
        ]);
    }

    public function destroy(IncomingLetter $incoming_letter): JsonResponse
    {
        Gate::authorize('delete', $incoming_letter);

        ActivityLogger::log('incoming-letters.delete', $incoming_letter, "Surat masuk {$incoming_letter->registration_number} dihapus.");
        $this->deleteFile($incoming_letter);
        $incoming_letter->delete();

        return response()->json([
            'message' => 'Surat masuk dihapus.',
        ]);
    }

    /**
     * Terminal transition into the archive with optional
     * classification and retention scheduling.
     */
    public function archive(ArchiveLetterRequest $request, IncomingLetter $incoming_letter): JsonResponse
    {
        if ($incoming_letter->archive()->exists()) {
            return response()->json(['message' => 'Surat sudah diarsipkan.'], 422);
        }

        try {
            $archive = DB::transaction(function () use ($request, $incoming_letter) {
                $archive = ArchiveService::archive($incoming_letter, $request->user()->id, $request->validated());
                $incoming_letter->forceFill(['status' => IncomingLetter::STATUS_ARCHIVED])->save();

                return $archive;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['message' => 'Surat sudah diarsipkan.'], 422);
        }

        $archive->load(['category', 'classificationCode', 'retention', 'archiver']);

        ActivityLogger::log('incoming-letters.archive', $incoming_letter, "Surat masuk {$incoming_letter->registration_number} diarsipkan.");

        return response()->json([
            'message' => 'Surat masuk diarsipkan.',
            'data' => new ArchiveResource($archive),
        ], 201);
    }

    /**
     * Authorized file download under the original filename.
     */
    public function download(IncomingLetter $incoming_letter): StreamedResponse|JsonResponse
    {
        Gate::authorize('download', $incoming_letter);

        if (! $incoming_letter->hasFile() || ! Storage::exists($incoming_letter->file_path)) {
            return response()->json(['message' => 'Berkas tidak ditemukan.'], 404);
        }

        return Storage::download($incoming_letter->file_path, $incoming_letter->file_name);
    }

    /**
     * Store an upload under a generated safe name. The original name
     * is kept as metadata only — never as a storage path.
     *
     * @return array<string, mixed>
     */
    private function storeFile(\Illuminate\Http\UploadedFile $file): array
    {
        $path = $file->store('incoming-letters');
        $cleanName = preg_replace('/[\r\n"]+/', '', basename($file->getClientOriginalName() ?? 'berkas'));
        $cleanName = mb_substr($cleanName !== '' ? $cleanName : 'berkas', 0, 255);

        return [
            'file_path' => $path,
            'file_name' => $cleanName,
            'file_mime' => Storage::mimeType($path) ?: $file->getMimeType(),
            'file_size' => $file->getSize(),
        ];
    }

    private function deleteFile(IncomingLetter $letter): void
    {
        if ($letter->file_path !== null && Storage::exists($letter->file_path)) {
            Storage::delete($letter->file_path);
        }
    }
}
