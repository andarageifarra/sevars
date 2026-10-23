<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $query = Category::with(['parent:id,name'])->withCount('archives');

        if ($request->filled('search')) {
            $search = '%'.$request->string('search')->toString().'%';
            $query->where(fn ($q) => $q
                ->where('name', 'like', $search)
                ->orWhere('code', 'like', $search));
        }

        $query->orderBy('name');

        return CategoryResource::collection($query->paginate(15))->response();
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = Category::create($request->validated());
        $category->load('parent');

        ActivityLogger::log('categories.create', $category, "Kategori “{$category->name}” dibuat.");

        return response()->json([
            'message' => 'Kategori dibuat.',
            'data' => new CategoryResource($category),
        ], 201);
    }

    public function show(Category $category): JsonResponse
    {
        Gate::authorize('view', Category::class);
        $category->load(['parent:id,name'])->loadCount('archives');

        return response()->json([
            'data' => new CategoryResource($category),
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): JsonResponse
    {
        $category->update($request->validated());
        $category->load('parent');

        ActivityLogger::log('categories.update', $category, "Kategori “{$category->name}” diperbarui.");

        return response()->json([
            'message' => 'Kategori diperbarui.',
            'data' => new CategoryResource($category),
        ]);
    }

    public function destroy(Category $category): JsonResponse
    {
        Gate::authorize('delete', $category);

        ActivityLogger::log('categories.delete', $category, "Kategori “{$category->name}” dihapus.");

        // Archives keep their history; the category link nulls out.
        $category->delete();

        return response()->json([
            'message' => 'Kategori dihapus.',
        ]);
    }
}
