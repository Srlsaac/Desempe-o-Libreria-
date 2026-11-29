<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BookRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BookController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Book::class);

        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $books = Book::with(['category', 'author'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('active', true))
            ->when($user->isAdmin() && $request->filled('active'), fn ($q) => $q->where('active', $request->boolean('active')))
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
            ->paginate($perPage)
            ->withQueryString();

        return BookResource::collection($books);
    }

    public function show(Request $request, Book $book): BookResource
    {
        Gate::authorize('view', $book);

        abort_unless($request->user()->isAdmin() || $book->active, 404);

        return new BookResource($book->load(['category', 'author']));
    }

    public function store(BookRequest $request): BookResource
    {
        $data = $request->validated();
        $data['copies_available'] = $data['copies_total'];
        $data['active'] = $data['active'] ?? true;

        $book = Book::create($data);

        return new BookResource($book->load(['category', 'author']));
    }

    public function update(BookRequest $request, Book $book): BookResource
    {
        $data = $request->validated();

        if (isset($data['copies_total'])) {
            $prestadas = $book->copies_total - $book->copies_available;

            if ($data['copies_total'] < $prestadas) {
                throw ValidationException::withMessages([
                    'copies_total' => ["No puede ser menor a las copias prestadas actualmente ({$prestadas})."],
                ]);
            }

            $data['copies_available'] = $data['copies_total'] - $prestadas;
        }

        $book->update($data);

        return new BookResource($book->load(['category', 'author']));
    }

    public function destroy(Book $book): JsonResponse|Response
    {
        Gate::authorize('delete', $book);

        if ($book->loans()->exists()) {
            return response()->json(['message' => 'No se puede eliminar: el libro tiene préstamos asociados.'], 422);
        }

        if ($book->cover_image) {
            Storage::delete($book->cover_image);
        }

        $book->delete();

        return response()->noContent();
    }
}