<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLetterTemplateRequest;
use App\Http\Requests\UpdateLetterTemplateRequest;
use App\Http\Resources\LetterTemplateResource;
use App\Models\LetterTemplate;
use App\Services\ActivityLogger;
use App\Services\LetterTemplateDocumentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Throwable;

class LetterTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LetterTemplate::class);

        $query = LetterTemplate::with('creator')
            ->withCount('outgoingLetters')
            ->whereNotNull('metadata->word_template_path');

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('name', 'like', $search)
                ->orWhere('category', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('type')) {
            $query->where('type', $request->string('type')->toString());
        }

        $query->orderByDesc('id');
        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        return LetterTemplateResource::collection($query->paginate($perPage))->response();
    }

    public function store(
        StoreLetterTemplateRequest $request,
        LetterTemplateDocumentStorage $documentStorage
    ): JsonResponse {
        $validated = $request->validated();
        $data = array_intersect_key($validated, array_flip(['name', 'category']));
        $metadata = [];
        $storedFiles = [];

        try {
            $stored = $documentStorage->store($request->file('docx_file'), 'docx_file');
            $storedFiles[] = $stored;
            $metadata['word_template_path'] = $stored['path'];
            $metadata['word_template_original_name'] = $stored['original_name'];
            $data['body'] = '';
            $data['metadata'] = $metadata;
            $template = new LetterTemplate($data);
            $template->forceFill([
                'placeholders' => $stored['placeholders'],
                'created_by' => $request->user()->id,
            ])->save();
        } catch (Throwable $exception) {
            foreach ($storedFiles as $storedFile) {
                $documentStorage->delete($storedFile['path']);
            }

            throw $exception;
        }

        // Refresh so DB defaults (status) are reflected in the response.
        $template->refresh();
        $template->load('creator');

        ActivityLogger::log('templates.create', $template, "Template “{$template->name}” dibuat.");

        return response()->json([
            'message' => 'Template surat dibuat.',
            'data' => new LetterTemplateResource($template),
        ], 201);
    }

    public function show(LetterTemplate $letter_template): JsonResponse
    {
        Gate::authorize('view', LetterTemplate::class);

        $letter_template->load('creator')->loadCount('outgoingLetters');
        $data = (new LetterTemplateResource($letter_template))->toArray(request());

        return response()->json([
            'data' => $data,
        ]);
    }

    public function update(
        UpdateLetterTemplateRequest $request,
        LetterTemplate $letter_template,
        LetterTemplateDocumentStorage $documentStorage
    ): JsonResponse {
        $validated = $request->validated();
        $data = array_intersect_key($validated, array_flip(['name', 'category']));
        $metadata = $letter_template->metadata ?? [];
        $previousDocumentPaths = $this->documentPaths($letter_template->metadata ?? []);
        $managedMetadataKeys = [
            'official_template_key',
            'word_template_path',
            'word_template_original_name',
            'word_template_variant_paths',
            'word_template_variant_original_names',
        ];
        foreach ($managedMetadataKeys as $key) {
            unset($metadata[$key]);
        }
        foreach ($managedMetadataKeys as $key) {
            if (array_key_exists($key, $letter_template->metadata ?? [])) {
                $metadata[$key] = $letter_template->metadata[$key];
            }
        }
        $storedFiles = [];

        try {
            if ($request->hasFile('docx_file')) {
                $stored = $documentStorage->store($request->file('docx_file'), 'docx_file');
                $storedFiles[] = $stored;
                unset($metadata['official_template_key']);
                $metadata['word_template_path'] = $stored['path'];
                $metadata['word_template_original_name'] = $stored['original_name'];
                unset($metadata['word_template_variant_paths'], $metadata['word_template_variant_original_names']);
            }

            $data['metadata'] = $metadata;
            $letter_template->fill($data);
            if ($storedFiles !== []) {
                $letter_template->placeholders = $storedFiles[0]['placeholders'];
            }
            $letter_template->updated_by = $request->user()->id;
            $letter_template->save();
        } catch (Throwable $exception) {
            foreach ($storedFiles as $storedFile) {
                $documentStorage->delete($storedFile['path']);
            }

            throw $exception;
        }

        if (! $letter_template->outgoingLetters()->exists()) {
            $currentDocumentPaths = $this->documentPaths($letter_template->metadata ?? []);
            foreach (array_diff($previousDocumentPaths, $currentDocumentPaths) as $path) {
                $documentStorage->deleteIfOrphaned($path, $letter_template->id);
            }
        }

        $letter_template->load('creator');

        ActivityLogger::log('templates.update', $letter_template, "Template “{$letter_template->name}” diperbarui.");

        return response()->json([
            'message' => 'Template surat diperbarui.',
            'data' => new LetterTemplateResource($letter_template),
        ]);
    }

    public function destroy(
        LetterTemplate $letter_template,
        LetterTemplateDocumentStorage $documentStorage
    ): JsonResponse {
        Gate::authorize('delete', $letter_template);

        $documentPaths = $this->documentPaths($letter_template->metadata ?? []);
        $hasLetters = $letter_template->outgoingLetters()->exists();
        ActivityLogger::log('templates.delete', $letter_template, "Template “{$letter_template->name}” dihapus.");

        // Letters keep their content snapshot; template_id nulls out.
        $letter_template->delete();

        if (! $hasLetters) {
            foreach ($documentPaths as $path) {
                $documentStorage->deleteIfOrphaned($path);
            }
        }

        return response()->json([
            'message' => 'Template surat dihapus. Surat yang sudah dibuat tidak berubah.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return list<string>
     */
    private function documentPaths(array $metadata): array
    {
        $paths = [
            $metadata['word_template_path'] ?? null,
            ...array_values($metadata['word_template_variant_paths'] ?? []),
        ];

        return array_values(array_unique(array_filter($paths, 'is_string')));
    }
}
