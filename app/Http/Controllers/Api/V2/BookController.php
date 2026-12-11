<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Resources\V2\BookResource;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BookController extends Controller
{
    /**
     * Listar libros (v2)
     *
     * Misma búsqueda y filtros que la v1, pero con stock anidado, autor y categoría
     * como objetos, y un bloque `pagination` en lugar de `links` y `meta`.
     */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Book::class);

        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $books = Book::with(['category', 'author'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('active', true))
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.mb_strtolower($request->query('search')).'%';

                $q->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(title) LIKE ?', [$term])
                        ->orWhereHas('author', fn ($a) => $a->whereRaw('LOWER(name) LIKE ?', [$term]));
                });
            })
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')))
            ->when($request->filled('author_id'), fn ($q) => $q->where('author_id', $request->integer('author_id')))
            ->when($request->boolean('available'), fn ($q) => $q->where('copies_available', '>', 0))
            ->orderBy('title')
            ->paginate($perPage);

        return response()->json([
            'data' => BookResource::collection($books->getCollection())->resolve(),
            'pagination' => [
                'page' => $books->currentPage(),
                'per_page' => $books->perPage(),
                'total' => $books->total(),
                'pages' => $books->lastPage(),
                'has_next' => $books->hasMorePages(),
            ],
        ]);
    }

    /**
     * Ver libro (v2)
     */
    public function show(Request $request, Book $book): BookResource
    {
        Gate::authorize('view', $book);

        abort_unless($request->user()->isAdmin() || $book->active, 404);

        return new BookResource($book->load(['category', 'author']));
    }
}