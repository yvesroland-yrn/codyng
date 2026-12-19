<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\ActivityLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crée (ou promeut) le premier super administrateur, notamment en
 * production où aucun compte de démonstration n'existe.
 * Le mot de passe est demandé de façon masquée, jamais en argument.
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'codyng:create-super-admin {email} {--name=}';

    protected $description = 'Crée ou promeut un compte super administrateur (accès à /admin)';

    public function handle(ActivityLogger $logger): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $existing = User::withTrashed()->where('email', $email)->first();
        $name = $this->option('name') ?: $existing?->name ?: $this->ask('Nom complet');

        $password = null;
        if (! $existing) {
            $password = $this->secret('Mot de passe (8 caractères minimum, lettres et chiffres)');
            $confirm = $this->secret('Confirmez le mot de passe');
            if ($password !== $confirm) {
                $this->error('Les mots de passe ne correspondent pas.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:190'],
                'name' => ['required', 'string', 'max:120'],
                'password' => $existing ? ['nullable'] : ['required', Password::min(8)->letters()->numbers()],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->callSilently('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $user = DB::transaction(function () use ($existing, $email, $name, $password) {
            $user = $existing ?? new User(['email' => $email]);
            $user->name = $name;
            if ($password !== null) {
                $user->password = $password;
            }
            $user->is_active = true;
            $user->email_verified_at ??= now();
            $user->save();
            if ($user->trashed()) {
                $user->restore();
            }
            $user->syncRoles([Role::SuperAdmin->value]);

            return $user;
        });

        $logger->log($existing ? 'user.updated' : 'user.created', $user, ['role' => Role::SuperAdmin->value, 'via' => 'console'], $user);
        $this->info("Super administrateur prêt : {$user->email}. Connexion sur ".rtrim(config('app.url'), '/').'/admin');

        return self::SUCCESS;
    }
}
