<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\AiProviders\Pages\CreateAiProvider;
use App\Filament\Resources\AiProviders\Pages\EditAiProvider;
use App\Filament\Resources\MessageTemplates\Pages\ManageMessageTemplates;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Prospects\Pages\ListProspects;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Widgets\AiUsageStats;
use App\Filament\Widgets\CommercialStats;
use App\Filament\Widgets\PipelineChart;
use App\Filament\Widgets\SalesChart;
use App\Models\ActivityLog;
use App\Models\AiProvider;
use App\Models\Campaign;
use App\Models\MessageTemplate;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Prospect;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\AiProviderSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ForeverCatalogueSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/**
 * Espace d'administration web (Filament) : accès par rôle, cloisonnement,
 * gestion des comptes, rôles, catalogue, fournisseurs IA et conformité.
 */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    private function admin(Role $role = Role::Admin, array $attributes = []): User
    {
        $user = $this->makeUser($role, $attributes);
        $this->actingAs($user);

        return $user;
    }

    // ---- Accès ------------------------------------------------------------

    public function test_only_admin_roles_can_open_the_panel(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');

        foreach ([Role::SalesRep, Role::User] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin')->assertForbidden();
        }
        $this->actingAs($this->makeUser(Role::Admin, ['is_active' => false]))->get('/admin')->assertForbidden();

        foreach ([Role::SuperAdmin, Role::Admin, Role::SalesManager] as $role) {
            $this->actingAs($this->makeUser($role))->get('/admin')->assertOk()->assertSee('Tableau de bord');
        }
    }

    public function test_every_page_renders_for_super_admin(): void
    {
        $this->admin(Role::SuperAdmin);
        $this->seed([AiProviderSeeder::class, ForeverCatalogueSeeder::class, DemoSeeder::class]);
        $product = Product::first();
        $prospect = Prospect::first();
        $sale = Sale::first();
        $campaign = Campaign::first();
        $role = SpatieRole::findByName('admin');
        $provider = AiProvider::first();
        $user = User::role('user')->first();

        $urls = [
            '/admin', '/admin/users', '/admin/users/create', "/admin/users/{$user->id}/edit",
            '/admin/roles', "/admin/roles/{$role->id}/edit", '/admin/activity-logs',
            '/admin/products', '/admin/products/create', "/admin/products/{$product->id}", "/admin/products/{$product->id}/edit",
            '/admin/product-categories', '/admin/prospects', "/admin/prospects/{$prospect->id}",
            '/admin/campaigns', '/admin/sales', '/admin/message-templates',
            '/admin/ai-providers', '/admin/ai-providers/create', "/admin/ai-providers/{$provider->id}/edit",
            '/admin/ai-usage-logs', '/admin/profile',
        ];
        if ($sale) {
            $urls[] = "/admin/sales/{$sale->id}";
        }
        if ($campaign) {
            $urls[] = "/admin/campaigns/{$campaign->id}";
        }
        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dashboard_widgets_render_with_real_figures(): void
    {
        $this->admin(Role::SuperAdmin);
        $this->seed([AiProviderSeeder::class, ForeverCatalogueSeeder::class, DemoSeeder::class]);

        Livewire::test(CommercialStats::class)->assertOk()->assertSee('Chiffre d');
        Livewire::test(SalesChart::class)->assertOk();
        Livewire::test(PipelineChart::class)->assertOk();
        Livewire::test(AiUsageStats::class)->assertOk()->assertSee('Appels IA');
    }

    public function test_sales_manager_sees_only_team_pages_and_data(): void
    {
        $manager = $this->admin(Role::SalesManager);
        $member = $this->makeUser(Role::SalesRep, ['manager_id' => $manager->id]);
        $outsider = $this->makeUser(Role::SalesRep);
        $mine = Prospect::factory()->for($member)->create();
        $other = Prospect::factory()->for($outsider)->create();

        foreach (['/admin/users', '/admin/roles', '/admin/ai-providers', '/admin/activity-logs', '/admin/message-templates', '/admin/products/create'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/admin/prospects')->assertOk();
        $this->get("/admin/prospects/{$mine->id}")->assertOk();
        $this->get("/admin/prospects/{$other->id}")->assertNotFound();

        Livewire::test(ListProspects::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }

    // ---- Utilisateurs -----------------------------------------------------

    public function test_admin_creates_user_with_role_and_manager(): void
    {
        $this->admin();
        $manager = $this->makeUser(Role::SalesManager);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Awa Traoré', 'email' => 'awa@example.ci', 'phone' => '0707000000',
                'role' => 'sales_rep', 'manager_id' => $manager->id,
                'password' => 'Secret2026', 'password_confirmation' => 'Secret2026',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'awa@example.ci')->firstOrFail();
        $this->assertTrue($user->hasRole('sales_rep'));
        $this->assertSame($manager->id, $user->manager_id);
        $this->assertTrue(Hash::check('Secret2026', $user->password));
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.created', 'subject_id' => $user->id]);
        $this->assertStringNotContainsString('Secret2026', ActivityLog::latest('id')->first()->toJson());
    }

    public function test_admin_cannot_grant_super_admin_nor_edit_a_super_admin(): void
    {
        $this->admin();
        $super = $this->makeUser(Role::SuperAdmin);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'X', 'email' => 'x@example.ci', 'role' => 'super_admin',
                'password' => 'Secret2026', 'password_confirmation' => 'Secret2026',
            ])
            ->call('create')
            ->assertHasFormErrors(['role']);
        $this->assertDatabaseMissing('users', ['email' => 'x@example.ci']);

        $this->get("/admin/users/{$super->id}/edit")->assertForbidden();
    }

    public function test_admin_cannot_delete_or_demote_self(): void
    {
        $admin = $this->admin();

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($admin));

        Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
            ->fillForm(['name' => 'Nouveau nom'])
            ->call('save')
            ->assertHasNoFormErrors();
        $admin->refresh();
        $this->assertSame('Nouveau nom', $admin->name);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertTrue($admin->is_active);
    }

    public function test_deactivating_user_revokes_mobile_tokens(): void
    {
        $this->admin();
        $rep = $this->makeUser(Role::SalesRep);
        $rep->createToken('mobile');

        Livewire::test(EditUser::class, ['record' => $rep->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($rep->refresh()->is_active);
        $this->assertSame(0, $rep->tokens()->count());
    }

    // ---- Rôles ------------------------------------------------------------

    public function test_super_admin_edits_role_permissions_but_not_super_admin_role(): void
    {
        $this->admin(Role::SuperAdmin);
        $role = SpatieRole::findByName('sales_rep');

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['permission_names' => ['prospects.manage', 'ai.use']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['prospects.manage', 'ai.use'], $role->refresh()->permissions->pluck('name')->all());
        $this->assertDatabaseHas('activity_logs', ['action' => 'role.permissions_updated']);

        $super = SpatieRole::findByName('super_admin');
        $this->get("/admin/roles/{$super->id}/edit")->assertForbidden();
    }

    // ---- Catalogue et modèles --------------------------------------------

    public function test_product_creation_generates_slug_and_rejects_medical_claims(): void
    {
        $this->admin();
        $category = ProductCategory::first() ?? ProductCategory::create(['name' => 'Boissons']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Aloe Vera Gel', 'reference' => '715', 'product_category_id' => $category->id,
                'price' => 23000, 'selling_points' => ['Guérit le diabète'],
            ])
            ->call('create')
            ->assertHasFormErrors(['selling_points']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Aloe Vera Gel', 'reference' => '715', 'product_category_id' => $category->id,
                'price' => 23000, 'selling_points' => ['Riche en pulpe d\'aloe vera'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('reference', '715')->firstOrFail();
        $this->assertSame('aloe-vera-gel', $product->slug);
        $this->assertSame('XOF', $product->currency);
        $this->assertNotNull($product->last_verified_at);
    }

    public function test_shared_message_templates_only(): void
    {
        $user = $this->admin();
        MessageTemplate::create(['user_id' => $user->id, 'name' => 'Perso', 'type' => 'first_contact', 'tone' => 'natural', 'channel' => 'whatsapp', 'body' => 'Bonjour']);

        Livewire::test(ManageMessageTemplates::class)
            ->assertDontSee('Perso')
            ->callAction('create', [
                'name' => 'Relance douce', 'type' => 'follow_up_no_reply', 'tone' => 'friendly', 'channel' => 'whatsapp',
                'body' => 'Bonjour {prenom}, avez-vous pu réfléchir ?',
            ])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('message_templates', ['name' => 'Relance douce', 'user_id' => null]);
    }

    // ---- Fournisseurs IA --------------------------------------------------

    public function test_ai_provider_key_is_encrypted_and_never_sent_back(): void
    {
        $this->admin();

        Livewire::test(CreateAiProvider::class)
            ->fillForm([
                'name' => 'Claude test', 'driver' => 'anthropic', 'model' => 'claude-opus-5-5',
                'api_key' => 'sk-ant-test-123456', 'is_active' => true, 'is_default' => true,
                'input_price_per_mtok' => 4, 'output_price_per_mtok' => 20,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $provider = AiProvider::where('name', 'Claude test')->firstOrFail();
        $this->assertSame('sk-ant-test-123456', $provider->api_key);
        $this->assertStringNotContainsString('sk-ant-test-123456', (string) $provider->getRawOriginal('api_key'));
        $this->assertSame(1, AiProvider::where('is_default', true)->count());

        $this->get("/admin/ai-providers/{$provider->id}/edit")->assertOk()->assertDontSee('sk-ant-test-123456');

        // Laisser le champ vide conserve la clé ; l'interrupteur l'efface.
        Livewire::test(EditAiProvider::class, ['record' => $provider->getRouteKey()])
            ->assertFormSet(['api_key' => null])
            ->fillForm(['model' => 'claude-sonnet-5-5'])
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('sk-ant-test-123456', $provider->refresh()->api_key);

        Livewire::test(EditAiProvider::class, ['record' => $provider->getRouteKey()])
            ->fillForm(['remove_api_key' => true])
            ->call('save')->assertHasNoFormErrors();
        $this->assertNull($provider->refresh()->api_key);
        $this->assertStringNotContainsString('sk-ant', ActivityLog::all()->toJson());
    }

    public function test_ai_provider_connection_test_uses_gateway(): void
    {
        $this->admin();
        $provider = AiProvider::create(['name' => 'Démo', 'driver' => 'fake', 'model' => 'demo', 'is_active' => true]);

        Livewire::test(EditAiProvider::class, ['record' => $provider->getRouteKey()])
            ->callAction('test')
            ->assertNotified('Connexion réussie');

        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'connection_test', 'status' => 'success']);
    }

    // ---- Prospects --------------------------------------------------------

    public function test_manager_reassigns_prospect_within_team_only(): void
    {
        $manager = $this->admin(Role::SalesManager);
        $a = $this->makeUser(Role::SalesRep, ['manager_id' => $manager->id]);
        $b = $this->makeUser(Role::SalesRep, ['manager_id' => $manager->id]);
        $outsider = $this->makeUser(Role::SalesRep);
        $prospect = Prospect::factory()->for($a)->create();

        Livewire::test(ListProspects::class)
            ->callAction(TestAction::make('reassign')->table($prospect), ['user_id' => $b->id])
            ->assertHasNoActionErrors();
        $this->assertSame($b->id, $prospect->refresh()->user_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'prospect.reassigned', 'subject_id' => $prospect->id]);

        Livewire::test(ListProspects::class)
            ->callAction(TestAction::make('reassign')->table($prospect), ['user_id' => $outsider->id])
            ->assertHasActionErrors(['user_id']);
        $this->assertSame($b->id, $prospect->refresh()->user_id);
    }

    // ---- Premier super administrateur ------------------------------------

    public function test_console_command_creates_super_admin(): void
    {
        $this->artisan('codyng:create-super-admin', ['email' => 'Patron@Example.ci', '--name' => 'Patron'])
            ->expectsQuestion('Mot de passe (8 caractères minimum, lettres et chiffres)', 'Secret2026')
            ->expectsQuestion('Confirmez le mot de passe', 'Secret2026')
            ->assertSuccessful();

        $user = User::where('email', 'patron@example.ci')->firstOrFail();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue(Hash::check('Secret2026', $user->password));
        $this->actingAs($user)->get('/admin')->assertOk();
    }
}
