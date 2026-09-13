<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ActivityLogController extends Controller
{
    /**
     * Audit trail. Admin-only by route middleware.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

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
        Gate::authorize('viewAny', User::class);

        return response()->json([
            'data' => ActivityLog::distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
