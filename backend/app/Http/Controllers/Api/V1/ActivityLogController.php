<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    /**
     * Audit trail. Admin-only by route middleware.
     */
    public function index(Request $request): JsonResponse
    {
        $query = ActivityLog::with('user')->orderByDesc('id');

        if ($request->filled('action')) {
            $query->where('action', $request->string('action')->toString());
        }

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('description', 'like', $search)
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $search)));
        }

        return ActivityLogResource::collection($query->paginate(20))->response();
    }

    /**
     * Distinct action names for filter dropdowns.
     */
    public function actions(): JsonResponse
    {
        return response()->json([
            'data' => ActivityLog::distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
