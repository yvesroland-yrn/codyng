<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Throwable;

/**
 * Préparation de la base au démarrage d'un conteneur (Vercel, etc.),
 * pour un hébergement sans accès en ligne de commande :
 *
 * 1. applique les migrations quand la liste des fichiers a changé
 *    (sinon une seule requête, pour un démarrage rapide) ;
 * 2. à la toute première installation, charge les données de production
 *    (rôles, référentiels, catalogue officiel, modèles, fournisseurs IA) ;
 *    ensuite, ne resynchronise que les rôles et permissions ;
 * 3. crée le premier super administrateur à partir de CODYNG_ADMIN_EMAIL /
 *    CODYNG_ADMIN_PASSWORD s'il n'en existe aucun.
 */
class Deploy extends Command
{
    protected $signature = 'codyng:deploy';

    protected $description = 'Migre la base, charge les données initiales et crée le premier super administrateur';

    private const HASH_KEY = 'deploy.migrations_hash';

    private const INSTALLED_KEY = 'deploy.installed_at';

    public function handle(ActivityLogger $logger): int
    {
        try {
            $hash = md5(collect(File::files(database_path('migrations')))->map->getFilename()->sort()->implode('|'));
            $ready = Schema::hasTable('app_settings');
            $current = $ready ? AppSetting::whereNull('user_id')->where('key', self::HASH_KEY)->value('value') : null;

            if ($current !== $hash) {
                $this->call('migrate', ['--force' => true]);
                $installed = AppSetting::whereNull('user_id')->where('key', self::INSTALLED_KEY)->exists();
                if ($installed) {
                    $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);
                } else {
                    $this->call('db:seed', ['--force' => true]);
                    AppSetting::updateOrCreate(['user_id' => null, 'key' => self::INSTALLED_KEY], ['value' => now()->toIso8601String()]);
                }
                AppSetting::updateOrCreate(['user_id' => null, 'key' => self::HASH_KEY], ['value' => $hash]);
                $this->info('Base de données à jour.');
            }

            $this->bootstrapSuperAdmin($logger);
        } catch (Throwable $e) {
            // Le site démarre quand même : l'erreur est visible dans les journaux.
            $this->error('Préparation de la base impossible : '.$e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function bootstrapSuperAdmin(ActivityLogger $logger): void
    {
        $email = mb_strtolower(trim((string) config('codyng.bootstrap_admin.email')));
        $password = (string) config('codyng.bootstrap_admin.password');
        if ($email === '' || $password === '' || User::role(Role::SuperAdmin->value)->exists()) {
            return;
        }

        $validator = Validator::make(compact('email', 'password'), [
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', Password::min(10)->letters()->numbers()],
        ]);
        if ($validator->fails()) {
            $this->warn('Super administrateur non créé : '.implode(' ', $validator->errors()->all()));

            return;
        }

        $user = User::withTrashed()->firstOrNew(['email' => $email]);
        $user->forceFill([
            'name' => $user->name ?: (string) (config('codyng.bootstrap_admin.name') ?: 'Super administrateur'),
            'password' => $password,
            'is_active' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'deleted_at' => null,
        ])->save();
        $user->syncRoles([Role::SuperAdmin->value]);
        $logger->log('user.created', $user, ['role' => Role::SuperAdmin->value, 'via' => 'deploy'], $user);
        $this->info("Super administrateur créé : {$email}. Retirez CODYNG_ADMIN_PASSWORD des variables d'environnement.");
    }
}
