<?php

namespace App\Providers;

use App\Enums\Role;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Détecte en développement les requêtes N+1 et les attributs inconnus.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Le super administrateur a toutes les permissions.
        Gate::before(fn ($user) => $user->hasRole(Role::SuperAdmin->value) ? true : null);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Appels IA : coûteux, donc plus limités.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
