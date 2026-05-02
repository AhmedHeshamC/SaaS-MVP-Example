<?php

namespace App\Providers;

use App\Models\Comment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Moderation gate for comments
        Gate::define('moderate', function ($user, Comment $comment) {
            return $user->isAdmin();
        });
    }
}
