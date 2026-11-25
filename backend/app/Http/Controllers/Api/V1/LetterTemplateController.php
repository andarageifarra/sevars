<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLetterTemplateRequest;
use App\Http\Requests\UpdateLetterTemplateRequest;
use App\Http\Resources\LetterTemplateResource;
use App\Models\LetterTemplate;
use App\Services\ActivityLogger;
use App\Services\OutgoingLetterMasterTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class LetterTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', LetterTemplate::class);

        $query = LetterTemplate::with('creator')->withCount('outgoingLetters');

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

    public function store(StoreLetterTemplateRequest $request): JsonResponse
    {
        $template = new LetterTemplate($request->validated());

        // Placeholders and audit fields are system-managed.
        $template->forceFill([
            'placeholders' => LetterTemplate::extractPlaceholders($template->body),
            'created_by' => $request->user()->id,
        ])->save();

        // Refresh so DB defaults (status) are reflected in the response.
        $template->refresh();
        $template->load('creator');

        ActivityLogger::log('templates.create', $template, "Template “{$template->name}” dibuat.");

        return response()->json([
            'message' => 'Template surat dibuat.',
            'data' => new LetterTemplateResource($template),
        ], 201);
    }

    public function show(
        Request $request,
        LetterTemplate $letter_template,
        OutgoingLetterMasterTemplateService $masterTemplates
    ): JsonResponse {
        Gate::authorize('view', LetterTemplate::class);

        $letter_template->load('creator')->loadCount('outgoingLetters');
        $data = (new LetterTemplateResource($letter_template))->toArray(request());
        $metadata = $letter_template->metadata ?? [];
        $variants = $masterTemplates->documentVariantsForTemplate(
            $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null
        );
        $variant = $request->query('variant');
        if ($variant !== null) {
            $request->validate([
                'variant' => ['required', 'string', Rule::in(array_column($variants, 'id'))],
            ]);
        }
        $data['document_html'] = $masterTemplates->htmlForTemplate(
            $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null,
            $variant
        );
        $data['document_variants'] = $variants;
        $data['document_header_html'] = $masterTemplates->headerHtmlForTemplate(
            $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null
        );
        $data['document_page_setup'] = $masterTemplates->pageSetupForTemplate(
            $metadata['official_template_key'] ?? null,
            $metadata['word_template_path'] ?? null
        );

        return response()->json([
            'data' => $data,
        ]);
    }

    public function update(UpdateLetterTemplateRequest $request, LetterTemplate $letter_template): JsonResponse
    {
        $letter_template->update($request->validated());

        // Re-extract placeholders whenever the body changes.
        // Existing letters keep their own snapshot — never touched here.
        if ($request->has('body')) {
            $letter_template->forceFill([
                'placeholders' => LetterTemplate::extractPlaceholders($letter_template->body),
                'updated_by' => $request->user()->id,
            ])->save();
        }

        $letter_template->load('creator');

        ActivityLogger::log('templates.update', $letter_template, "Template “{$letter_template->name}” diperbarui.");

        return response()->json([
            'message' => 'Template surat diperbarui.',
            'data' => new LetterTemplateResource($letter_template),
        ]);
    }

    public function destroy(LetterTemplate $letter_template): JsonResponse
    {
        Gate::authorize('delete', $letter_template);

        ActivityLogger::log('templates.delete', $letter_template, "Template “{$letter_template->name}” dihapus.");

        // Letters keep their content snapshot; template_id nulls out.
        $letter_template->delete();

        return response()->json([
            'message' => 'Template surat dihapus. Surat yang sudah dibuat tidak berubah.',
        ]);
    }
}
