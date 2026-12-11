<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AuthorController;
use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\IsbnLookupController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\SummaryController;
use App\Http\Controllers\Api\V2\BookController as BookControllerV2;
use App\Http\Middleware\LogApiRequests;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(LogApiRequests::class)->group(function () {
    // Ruta pública de presentación: confirma que la API está activa.
    Route::get('/', function () {
        return response()->json([
            'name' => 'LibreApp API',
            'version' => 'v1',
            'status' => 'ok',
            'documentation' => url('/docs/v1'),
            'login' => url('/api/v1/login'),
        ]);
    });

    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    // Descarga de reportes: la firma de la URL (temporal) es la autorización.
    Route::get('reports/download', [ReportController::class, 'download'])
        ->middleware('signed')
        ->name('reports.download');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::get('summary', SummaryController::class);
        Route::get('isbn/{isbn}', IsbnLookupController::class);
        Route::get('authors', [AuthorController::class, 'index']);
        Route::get('reports/loans/link', [ReportController::class, 'link']);

        Route::apiResource('books', BookController::class);
        Route::apiResource('categories', CategoryController::class);

        Route::get('loans', [LoanController::class, 'index']);
        Route::post('loans', [LoanController::class, 'store']);
        Route::get('loans/{loan}', [LoanController::class, 'show']);
        Route::delete('loans/{loan}', [LoanController::class, 'destroy']);
        Route::patch('loans/{loan}/approve', [LoanController::class, 'approve']);
        Route::patch('loans/{loan}/reject', [LoanController::class, 'reject']);
        Route::patch('loans/{loan}/return', [LoanController::class, 'markReturned']);

        // Solo admin: lanza un error a propósito para comprobar que Sentry lo registra.
        Route::get('sentry-test', function (Request $request) {
            abort_unless($request->user()->isAdmin(), 403);

            throw new RuntimeException('Error de prueba generado desde la API (Sentry)');
        });
    });
});

// Versión 2: cambia el contrato de libros. Usa el mismo token y el mismo login de la v1.
Route::prefix('v2')->middleware(LogApiRequests::class)->group(function () {
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('books', [BookControllerV2::class, 'index']);
        Route::get('books/{book}', [BookControllerV2::class, 'show']);
    });
});