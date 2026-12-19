<?php

namespace Database\Seeders;

use App\Enums\InteractionType;
use App\Enums\Role;
use App\Models\Prospect;
use App\Models\ProspectSource;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Comptes de test et données de démonstration.
 *
 * Refuse de s'exécuter en production : les prospects y sont fictifs.
 * Les produits ne sont plus simulés : le catalogue officiel FOREVER
 * Côte d'Ivoire est chargé par ForeverCatalogueSeeder.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD_ENV = 'DEMO_PASSWORD';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder ne doit pas être exécuté en production.');
        }

        $password = env(self::PASSWORD_ENV, 'Codyng2026!');

        $accounts = [
            [Role::SuperAdmin, 'Super Admin', 'superadmin@codyng.test'],
            [Role::Admin, 'Admin Codyng', 'admin@codyng.test'],
            [Role::SalesManager, 'Awa Responsable', 'manager@codyng.test'],
            [Role::SalesRep, 'Koffi Commercial', 'commercial@codyng.test'],
            [Role::User, 'Aya Distributrice', 'user@codyng.test'],
        ];

        $users = [];
        foreach ($accounts as [$role, $name, $email]) {
            $user = User::updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password, 'is_active' => true]);
            $user->syncRoles([$role->value]);
            $users[$role->value] = $user;
        }
        $users['sales_rep']->update(['manager_id' => $users['sales_manager']->id]);

        $sources = ProspectSource::pluck('id')->all();
        foreach (['sales_rep', 'user'] as $roleKey) {
            $owner = $users[$roleKey];
            if ($owner->prospects()->exists()) {
                continue;
            }
            Prospect::factory()->count(25)->for($owner)->sequence(fn () => [
                'prospect_source_id' => fake()->randomElement($sources),
            ])->create()->each(function (Prospect $p) use ($owner) {
                if (in_array($p->stage->value, ['new', 'identified'], true)) {
                    return;
                }
                $p->interactions()->create([
                    'user_id' => $owner->id,
                    'type' => InteractionType::Whatsapp,
                    'summary' => 'Premier échange (donnée de démonstration)',
                    'occurred_at' => now()->subDays(random_int(1, 20)),
                ]);
            });
        }
    }
}
