<?php

use App\Http\Controllers\Api\TranslationController;
use App\Http\Controllers\Api\LocaleController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\ExportController;
use Illuminate\Support\Facades\Route;

// Search endpoint with stricter rate limiting
// Search endpoint with stricter rate limiting
Route::middleware(['throttle:search'])->group(function () {
    Route::get('translations/search', [TranslationController::class, 'search']);
});

// JSON API routes with standard rate limiting
Route::middleware(['throttle:api'])->group(function () {
    Route::apiResource('locales', LocaleController::class);
    Route::apiResource('tags', TagController::class);
    Route::apiResource('translations', TranslationController::class);
});

// Export endpoint - public or authenticated based on requirements
// Option 1: Public (for frontend apps)
Route::middleware('throttle:export')->group(function () {
    Route::get('export/{locale}', [ExportController::class, 'export']);
});

// Option 2: Authenticated (uncomment if needed)
// Route::middleware(['auth:sanctum', 'throttle:export'])->group(function () {
//     Route::get('export/{locale}', [ExportController::class, 'export']);
// });
