<?php

namespace App\Providers;

use App\Models\User;
use App\Policies\UserPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);

        // Convenience gates for SEVARS business functions.
        Gate::define('manage-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('approve-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('role', fn (User $user, string ...$slugs): bool => $user->hasRole(...$slugs));
    }
}
