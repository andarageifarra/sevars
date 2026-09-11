<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClassificationCodeRequest;
use App\Http\Requests\UpdateClassificationCodeRequest;
use App\Http\Resources\ClassificationCodeResource;
use App\Models\ClassificationCode;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ClassificationCodeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ClassificationCode::class);

        $query = ClassificationCode::withCount(['archives', 'retentions']);

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('code', 'like', $search)
                ->orWhere('title', 'like', $search));
        }

        $query->orderBy('code');

        return ClassificationCodeResource::collection($query->paginate(15))->response();
    }

    public function store(StoreClassificationCodeRequest $request): JsonResponse
    {
        $code = ClassificationCode::create($request->validated());

        ActivityLogger::log('classifications.create', $code, "Klasifikasi {$code->code} dibuat.");

        return response()->json([
            'message' => 'Kode klasifikasi dibuat.',
            'data' => new ClassificationCodeResource($code),
        ], 201);
    }

    public function show(ClassificationCode $classification_code): JsonResponse
    {
        Gate::authorize('view', ClassificationCode::class);
        $classification_code->loadCount(['archives', 'retentions']);

        return response()->json([
            'data' => new ClassificationCodeResource($classification_code),
        ]);
    }

    public function update(UpdateClassificationCodeRequest $request, ClassificationCode $classification_code): JsonResponse
    {
        $classification_code->update($request->validated());

        ActivityLogger::log('classifications.update', $classification_code, "Klasifikasi {$classification_code->code} diperbarui.");

        return response()->json([
            'message' => 'Kode klasifikasi diperbarui.',
            'data' => new ClassificationCodeResource($classification_code),
        ]);
    }

    public function destroy(ClassificationCode $classification_code): JsonResponse
    {
        Gate::authorize('delete', $classification_code);

        ActivityLogger::log('classifications.delete', $classification_code, "Klasifikasi {$classification_code->code} dihapus.");

        // Archives and retention rules keep history; links null out.
        $classification_code->delete();

        return response()->json([
            'message' => 'Kode klasifikasi dihapus.',
        ]);
    }
}
