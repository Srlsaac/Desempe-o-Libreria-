<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Category::class);

        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $categories = Category::withCount('books')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.mb_strtolower($request->query('search')).'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$term]);
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return CategoryResource::collection($categories);
    }

    public function show(Category $category): CategoryResource
    {
        Gate::authorize('view', $category);

        return new CategoryResource($category->loadCount('books'));
    }

    public function store(CategoryRequest $request): CategoryResource
    {
        $category = Category::create($request->validated());

        return new CategoryResource($category->loadCount('books'));
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());

        return new CategoryResource($category->loadCount('books'));
    }

    public function destroy(Category $category): JsonResponse|Response
    {
        Gate::authorize('delete', $category);

        if ($category->books()->exists()) {
            return response()->json(['message' => 'No se puede eliminar: la categoría tiene libros asociados.'], 422);
        }

        $category->delete();

        return response()->noContent();
    }
}