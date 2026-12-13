<?php

namespace App\Providers;

// use Illuminate\Support\Facades\Gate;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The model to policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        //
    ];

    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        Gate::before(function ($user, $ability) {
            if ($user->isInstitutionAccount()) {
                return in_array($ability, \App\Support\InstitutionPortal::PERMISSIONS, true);
            }
            $decision = app(\App\Services\MenuAccess::class)->legacyGrant($user, $ability);
            if ($decision !== null) return $decision;
            if (request()->isMethodSafe()
                && in_array($ability, \App\Support\AdminMenuAccess::navigationPermissionNames(), true)
                && \App\Support\AdminMenuAccess::hasFullNavigation($user)) return true;
            return $user->hasRole('Super Admin') ? true : null;
        });
    }
}
