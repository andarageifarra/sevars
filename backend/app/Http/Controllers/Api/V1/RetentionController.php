<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreRetentionRequest;
use App\Http\Requests\UpdateRetentionRequest;
use App\Http\Resources\RetentionResource;
use App\Models\Retention;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RetentionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Retention::class);

        $query = Retention::with('classificationCode')->withCount('archives');

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        $query->orderByDesc('id');

        return RetentionResource::collection($query->paginate(15))->response();
    }

    public function store(StoreRetentionRequest $request): JsonResponse
    {
        $retention = Retention::create($request->validated());

        // Refresh so DB defaults (status) are reflected in the response.
        $retention->refresh();
        $retention->load('classificationCode');

        ActivityLogger::log('retentions.create', $retention, "Jadwal “{$retention->name}” dibuat.");

        return response()->json([
            'message' => 'Jadwal retensi dibuat.',
            'data' => new RetentionResource($retention),
        ], 201);
    }

    public function show(Retention $retention): JsonResponse
    {
        Gate::authorize('view', Retention::class);
        $retention->load(['classificationCode'])->loadCount('archives');

        return response()->json([
            'data' => new RetentionResource($retention),
        ]);
    }

    public function update(UpdateRetentionRequest $request, Retention $retention): JsonResponse
    {
        $retention->update($request->validated());
        $retention->load('classificationCode');

        ActivityLogger::log('retentions.update', $retention, "Jadwal “{$retention->name}” diperbarui.");

        return response()->json([
            'message' => 'Jadwal retensi diperbarui.',
            'data' => new RetentionResource($retention),
        ]);
    }

    public function destroy(Retention $retention): JsonResponse
    {
        Gate::authorize('delete', $retention);

        ActivityLogger::log('retentions.delete', $retention, "Jadwal “{$retention->name}” dihapus.");

        // Existing archives keep their snapshotted schedule.
        $retention->delete();

        return response()->json([
            'message' => 'Jadwal retensi dihapus. Arsip yang sudah ada tidak berubah.',
        ]);
    }
}
