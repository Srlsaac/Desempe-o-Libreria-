<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\OpenLibraryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class IsbnLookupController extends Controller
{
    public function __invoke(string $isbn, OpenLibraryService $openLibrary): JsonResponse
    {
        $isbn = strtoupper(preg_replace('/[\s-]/', '', $isbn));

        if (! preg_match('/^(\d{9}[\dX]|\d{13})$/', $isbn)) {
            throw ValidationException::withMessages([
                'isbn' => ['El ISBN debe tener 10 o 13 dígitos.'],
            ]);
        }

        $result = $openLibrary->findByIsbn($isbn);

        return match ($result['status']) {
            'ok' => response()->json(['data' => $result['data']]),
            'not_found' => response()->json([
                'message' => 'No se encontró información para ese ISBN en Open Library.',
            ], 404),
            default => response()->json([
                'message' => 'El servicio externo no está disponible. Inténtalo de nuevo más tarde.',
            ], 503),
        };
    }
}