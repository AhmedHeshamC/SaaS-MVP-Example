<?php

namespace App\Providers;

use App\Models\ApiSource;
use App\Models\Comment;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    protected $policies = [
        ApiSource::class => \App\Policies\ApiSourcePolicy::class,
    ];

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->registerPolicies();

        // Moderation gate for comments
        Gate::define('moderate', function ($user, Comment $comment) {
            return $user->isAdmin();
        });
    }
}
