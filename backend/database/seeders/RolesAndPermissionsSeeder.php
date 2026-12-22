<?php

namespace Database\Seeders;

use App\Enums\Role as RoleName;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Rôles et permissions de CODYNG. Idempotent : peut être relancé en
 * production pour ajouter une nouvelle permission.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    /** Permission => description. */
    public const PERMISSIONS = [
        'prospects.manage' => 'Gérer ses prospects, notes, interactions et relances',
        'prospects.view_team' => 'Voir les prospects de son équipe',
        'sales.manage' => 'Enregistrer des ventes et des clients',
        'campaigns.manage' => 'Créer et suivre des campagnes',
        'ai.use' => "Utiliser l'agent Codyng IA",
        'reports.view_team' => 'Voir les rapports de son équipe',
        'reports.view_global' => 'Voir les statistiques globales',
        'inbox.manage' => 'Répondre aux clients et suivre leurs commandes et rendez-vous',
        'catalog.manage' => 'Administrer le catalogue et les catégories',
        'users.manage' => 'Gérer les utilisateurs',
        'roles.manage' => 'Gérer les rôles et permissions',
        'ai.configure' => 'Configurer les fournisseurs IA et les clés API',
        'logs.view' => 'Consulter les journaux',
        'settings.manage' => "Paramétrer l'application et les notifications",
        'backups.manage' => 'Gérer les sauvegardes',
    ];

    public const ROLE_PERMISSIONS = [
        'super_admin' => ['*'],
        'admin' => [
            'prospects.manage', 'prospects.view_team', 'sales.manage', 'campaigns.manage', 'ai.use',
            'reports.view_team', 'reports.view_global', 'inbox.manage', 'catalog.manage', 'users.manage',
            'ai.configure', 'logs.view', 'settings.manage', 'backups.manage',
        ],
        'sales_manager' => [
            'prospects.manage', 'prospects.view_team', 'sales.manage', 'campaigns.manage', 'ai.use',
            'reports.view_team', 'inbox.manage',
        ],
        'sales_rep' => ['prospects.manage', 'sales.manage', 'campaigns.manage', 'ai.use'],
        'user' => ['prospects.manage', 'sales.manage', 'campaigns.manage', 'ai.use'],
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(self::PERMISSIONS) as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (RoleName::cases() as $roleName) {
            $role = Role::findOrCreate($roleName->value, 'web');
            $perms = self::ROLE_PERMISSIONS[$roleName->value];
            $role->syncPermissions($perms === ['*'] ? array_keys(self::PERMISSIONS) : $perms);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
