<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use Illuminate\Http\JsonResponse;

class RoleController extends Controller
{
    /**
     * The fixed three SEVARS roles, for selects and filters.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Role::orderBy('id')->get(['id', 'slug', 'name']),
        ]);
    }
}
