<?php

use Illuminate\Support\Facades\Route;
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
    Route::get('/github/callback', [AuthController::class, 'githubCallback']);
});

// Protected auth routes
Route::prefix('v1/auth')->middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);
});

// Conference routes - public view
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    Route::get('/conferences', [ConferenceController::class, 'index']);
    Route::get('/conferences/{id}', [ConferenceController::class, 'show']);
    Route::get('/categories', [ConferenceController::class, 'categories']);

    // User's conferences (CRUD)
    Route::prefix('my-conferences')->group(function () {
        Route::get('/', [ConferenceController::class, 'myConferences']);
        Route::post('/', [ConferenceController::class, 'store']);
        Route::get('/{id}', [ConferenceController::class, 'show']);
        Route::put('/{id}', [ConferenceController::class, 'update']);
        Route::delete('/{id}', [ConferenceController::class, 'destroy']);
    });

    // RSVP routes
    Route::post('/conferences/{id}/rsvp', [RsvpController::class, 'store']);
    Route::delete('/conferences/{id}/rsvp', [RsvpController::class, 'destroy']);
    Route::get('/conferences/{id}/rsvp-counts', [RsvpController::class, 'counts']);

    // Comment routes
    Route::get('/conferences/{id}/comments', [CommentController::class, 'index']);
    Route::post('/conferences/{id}/comments', [CommentController::class, 'store']);
    Route::put('/comments/{id}', [CommentController::class, 'update']);
    Route::delete('/comments/{id}', [CommentController::class, 'destroy']);

    // Admin moderation routes (authorization handled in controller)
    Route::prefix('admin')->group(function () {
        Route::put('/comments/{id}', [CommentController::class, 'update']);
        Route::delete('/comments/{id}', [CommentController::class, 'destroy']);
    });
});