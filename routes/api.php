<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BookController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\IsbnLookupController;
use App\Http\Controllers\Api\V1\LoanController;
use App\Http\Controllers\Api\V1\SummaryController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);

        Route::get('summary', SummaryController::class);
        Route::get('isbn/{isbn}', IsbnLookupController::class);

        Route::apiResource('books', BookController::class);
        Route::apiResource('categories', CategoryController::class);

        Route::get('loans', [LoanController::class, 'index']);
        Route::post('loans', [LoanController::class, 'store']);
        Route::get('loans/{loan}', [LoanController::class, 'show']);
        Route::delete('loans/{loan}', [LoanController::class, 'destroy']);
        Route::patch('loans/{loan}/approve', [LoanController::class, 'approve']);
        Route::patch('loans/{loan}/reject', [LoanController::class, 'reject']);
        Route::patch('loans/{loan}/return', [LoanController::class, 'markReturned']);
    });
});