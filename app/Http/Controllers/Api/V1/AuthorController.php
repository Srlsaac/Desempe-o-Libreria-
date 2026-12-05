<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthorResource;
use App\Models\Author;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuthorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 50), 1), 100);

        $authors = Author::withCount('books')
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = '%'.mb_strtolower($request->query('search')).'%';
                $q->whereRaw('LOWER(name) LIKE ?', [$term]);
            })
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();

        return AuthorResource::collection($authors);
    }
}