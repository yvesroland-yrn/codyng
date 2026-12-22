<?php

namespace App\Providers;

use App\Enums\Role;
use App\Policies\RolePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role as SpatieRole;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Détecte en développement les requêtes N+1 et les attributs inconnus.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Le super administrateur a toutes les permissions (noms « domaine.action »).
        // Les règles des policies (viewAny, delete...) restent évaluées pour lui :
        // il ne peut pas, par exemple, supprimer son propre compte.
        Gate::before(fn ($user, string $ability) => str_contains($ability, '.') && $user->hasRole(Role::SuperAdmin->value) ? true : null);

        Gate::policy(SpatieRole::class, RolePolicy::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)
            ->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Les plateformes appellent depuis des adresses partagées : limite par canal.
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(600)
            ->by((string) $request->route('channel')));

        // Appels IA : coûteux, donc plus limités.
        RateLimiter::for('ai', fn (Request $request) => Limit::perMinute(20)
            ->by($request->user()?->id ?: $request->ip()));
    }
}
