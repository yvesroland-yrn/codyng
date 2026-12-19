<?php

namespace Database\Seeders;

use App\Enums\InteractionType;
use App\Enums\Role;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Prospect;
use App\Models\ProspectSource;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Comptes de test et données de démonstration.
 *
 * Refuse de s'exécuter en production : les prospects y sont fictifs et
 * les produits sont des emplacements marqués « DÉMO » sans prix, à
 * remplacer par le catalogue officiel FOREVER.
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

        $this->seedDemoProducts();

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

    private function seedDemoProducts(): void
    {
        $byCategory = [
            'aloe-vera' => ['DEMO-ALOE-01', 'DÉMO – Boisson à l\'Aloe Vera'],
            'soins-de-la-peau' => ['DEMO-SKIN-01', 'DÉMO – Gel pour la peau'],
            'nutrition' => ['DEMO-NUT-01', 'DÉMO – Complément nutritionnel'],
            'hygiene' => ['DEMO-HYG-01', 'DÉMO – Dentifrice'],
        ];

        foreach ($byCategory as $slug => [$ref, $name]) {
            $category = ProductCategory::where('slug', $slug)->first();
            if (! $category) {
                continue;
            }
            Product::firstOrCreate(['reference' => $ref], [
                'product_category_id' => $category->id,
                'name' => $name,
                'slug' => strtolower($ref),
                'description' => 'Produit de démonstration. Remplacez-le par la fiche officielle FOREVER.',
                'price' => null,
                'is_available' => true,
                'selling_points' => [],
            ]);
        }
    }
}
