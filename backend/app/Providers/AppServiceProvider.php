<?php

namespace App\Providers;

use App\Models\Archive;
use App\Models\Category;
use App\Models\ClassificationCode;
use App\Models\Disposition;
use App\Models\IncomingLetter;
use App\Models\LetterTemplate;
use App\Models\OutgoingLetter;
use App\Models\Retention;
use App\Models\Signature;
use App\Models\User;
use App\Policies\ArchivePolicy;
use App\Policies\CategoryPolicy;
use App\Policies\ClassificationCodePolicy;
use App\Policies\DispositionPolicy;
use App\Policies\IncomingLetterPolicy;
use App\Policies\LetterTemplatePolicy;
use App\Policies\OutgoingLetterPolicy;
use App\Policies\RetentionPolicy;
use App\Policies\SignaturePolicy;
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
        Gate::policy(IncomingLetter::class, IncomingLetterPolicy::class);
        Gate::policy(Disposition::class, DispositionPolicy::class);
        Gate::policy(LetterTemplate::class, LetterTemplatePolicy::class);
        Gate::policy(OutgoingLetter::class, OutgoingLetterPolicy::class);
        Gate::policy(Signature::class, SignaturePolicy::class);
        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(ClassificationCode::class, ClassificationCodePolicy::class);
        Gate::policy(Retention::class, RetentionPolicy::class);
        Gate::policy(Archive::class, ArchivePolicy::class);

        // Convenience gates for SEVARS business functions.
        Gate::define('manage-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('approve-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('role', fn (User $user, string ...$slugs): bool => $user->hasRole(...$slugs));
    }
}
