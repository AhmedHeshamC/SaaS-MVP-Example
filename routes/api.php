<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\ApiSourceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CommentController;
use App\Http\Controllers\Api\V1\ConferenceController;
use App\Http\Controllers\Api\V1\RsvpController;

// Public auth routes
Route::prefix('v1/auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    // GitHub OAuth
    Route::get('/github/redirect', [AuthController::class, 'githubRedirect']);
    Route::post('/github/callback', [AuthController::class, 'githubCallback']);
});

// Protected auth routes
Route::prefix('v1/auth')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
});

// Conference routes - public view
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/conferences', [ConferenceController::class, 'index'])->middleware('throttle:60,1');
    Route::get('/conferences/{id}', [ConferenceController::class, 'show'])->middleware('throttle:60,1');
    Route::get('/categories', [ConferenceController::class, 'categories'])->middleware('throttle:60,1');

    // User's conferences (CRUD)
    Route::prefix('my-conferences')->group(function () {
        Route::get('/', [ConferenceController::class, 'myConferences'])->middleware('throttle:60,1');
        Route::post('/', [ConferenceController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/{id}', [ConferenceController::class, 'show'])->middleware('throttle:60,1');
        Route::put('/{id}', [ConferenceController::class, 'update'])->middleware('throttle:20,1');
        Route::delete('/{id}', [ConferenceController::class, 'destroy'])->middleware('throttle:10,1');
    });

    // RSVP routes
    Route::post('/conferences/{id}/rsvp', [RsvpController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/conferences/{id}/rsvp', [RsvpController::class, 'destroy'])->middleware('throttle:20,1');
    Route::get('/conferences/{id}/rsvp-counts', [RsvpController::class, 'counts'])->middleware('throttle:60,1');

    // Comment routes
    Route::get('/conferences/{id}/comments', [CommentController::class, 'index'])->middleware('throttle:60,1');
    Route::post('/conferences/{id}/comments', [CommentController::class, 'store'])->middleware('throttle:15,1');
    Route::put('/comments/{id}', [CommentController::class, 'update'])->middleware('throttle:15,1');
    Route::delete('/comments/{id}', [CommentController::class, 'destroy'])->middleware('throttle:10,1');

    // Admin moderation routes (authorization handled in controller)
    Route::prefix('admin')->group(function () {
        Route::put('/comments/{id}', [CommentController::class, 'update']);
        Route::delete('/comments/{id}', [CommentController::class, 'destroy']);

        // API Source management routes
        Route::get('/api-sources', [ApiSourceController::class, 'index']);
        Route::post('/api-sources', [ApiSourceController::class, 'store'])->middleware('throttle:10,1');
        Route::get('/api-sources/{apiSource}', [ApiSourceController::class, 'show']);
        Route::put('/api-sources/{apiSource}', [ApiSourceController::class, 'update']);
        Route::delete('/api-sources/{apiSource}', [ApiSourceController::class, 'destroy']);

        // API source actions (sync is rate limited to prevent abuse)
        Route::post('/api-sources/{apiSource}/sync', [ApiSourceController::class, 'sync'])->middleware('throttle:5,1');
        Route::get('/api-sources/{apiSource}/sync-logs', [ApiSourceController::class, 'syncLogs']);
        Route::post('/api-sources/{apiSource}/test', [ApiSourceController::class, 'testConnection'])->middleware('throttle:10,1');
    });
});