<?php

namespace Tests\Feature;

use App\Ai\Data\AiResponse;
use App\Ai\Data\ToolCall;
use App\Ai\Providers\FakeProvider;
use App\Enums\Role;
use App\Models\AiMessage;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\AppSetting;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Prospect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AiAgentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        FakeProvider::reset();
        AiProvider::create(['name' => 'Test', 'driver' => 'fake', 'model' => 'demo', 'is_active' => true, 'is_default' => true,
            'input_price_per_mtok' => 4, 'output_price_per_mtok' => 20]);
    }

    protected function tearDown(): void
    {
        FakeProvider::reset();
        parent::tearDown();
    }

    // ---- Conversation et outils de lecture -----------------------------------

    public function test_agent_uses_read_tool_and_answers_from_real_data(): void
    {
        $user = $this->actingAsRole();
        $mine = Prospect::factory()->for($user)->create(['first_name' => 'Awa', 'last_name' => 'Koné']);
        Prospect::factory()->create(['first_name' => 'Autre']); // prospect d'un autre utilisateur

        FakeProvider::queue([
            new AiResponse(null, [new ToolCall('t1', 'search_prospects', ['query' => ''])], 100, 20, 'tool_use'),
            new AiResponse('Vous avez 1 prospect : Awa Koné.', [], 300, 40),
        ]);

        $res = $this->postJson('/api/v1/ai/conversations', ['message' => 'Montre mes prospects'])
            ->assertCreated()
            ->assertJsonPath('messages.0.content', 'Vous avez 1 prospect : Awa Koné.')
            ->assertJsonPath('messages.0.tools_used.0', 'search_prospects');

        // Le résultat d'outil envoyé au modèle ne contient que les prospects de l'utilisateur.
        $toolMessage = collect(FakeProvider::$requests[1]->messages)->firstWhere('role', 'tool');
        $this->assertStringContainsString('Awa', $toolMessage['content']);
        $this->assertStringNotContainsString('Autre', $toolMessage['content']);
        $this->assertFalse($toolMessage['is_error']);

        // Jetons et coût journalisés.
        $this->assertSame(2, AiUsageLog::where('user_id', $user->id)->count());
        $this->assertEqualsWithDelta((400 * 4 + 60 * 20) / 1_000_000, (float) AiUsageLog::sum('cost_usd'), 0.000001);

        $id = $res->json('data.id');
        $this->getJson("/api/v1/ai/conversations/{$id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Montre mes prospects')
            ->assertJsonCount(2, 'data.messages');
    }

    public function test_history_is_sent_on_next_message(): void
    {
        $user = $this->actingAsRole();
        FakeProvider::queue([new AiResponse('Bonjour !')]);
        $id = $this->postJson('/api/v1/ai/conversations', ['message' => 'Salut'])->json('data.id');

        FakeProvider::queue([new AiResponse('Très bien.')]);
        $this->postJson("/api/v1/ai/conversations/{$id}/messages", ['message' => 'Ça va ?'])->assertCreated();

        $messages = FakeProvider::$requests[0]->messages;
        $this->assertSame(['user', 'assistant', 'user'], array_column($messages, 'role'));
        $this->assertSame('Ça va ?', end($messages)['content']);
        $this->assertStringContainsString('Ne jamais inventer', FakeProvider::$requests[0]->system);
    }

    public function test_unknown_tool_and_invalid_input_return_errors_to_model(): void
    {
        $this->actingAsRole();
        FakeProvider::queue([
            new AiResponse(null, [
                new ToolCall('a', 'delete_everything', []),
                new ToolCall('b', 'get_prospect', ['prospect_id' => 'abc']),
            ], stopReason: 'tool_use'),
            new AiResponse('Désolé.'),
        ]);

        $this->postJson('/api/v1/ai/conversations', ['message' => 'test'])->assertCreated();

        $tools = collect(FakeProvider::$requests[1]->messages)->where('role', 'tool')->values();
        $this->assertCount(2, $tools);
        $this->assertTrue($tools[0]['is_error']);
        $this->assertTrue($tools[1]['is_error']);
    }

    public function test_conversations_are_private_even_for_admin(): void
    {
        $owner = $this->actingAsRole();
        FakeProvider::queue([new AiResponse('ok')]);
        $id = $this->postJson('/api/v1/ai/conversations', ['message' => 'secret'])->json('data.id');

        $this->actingAsRole(Role::Admin);
        $this->getJson("/api/v1/ai/conversations/{$id}")->assertNotFound();
        $this->getJson('/api/v1/ai/conversations')->assertOk()->assertJsonCount(0, 'data');
    }

    // ---- Actions soumises à confirmation ----------------------------------

    public function test_write_tool_creates_pending_action_then_confirm_executes(): void
    {
        $user = $this->actingAsRole();
        FakeProvider::queue([
            new AiResponse(null, [new ToolCall('c1', 'create_prospect', ['first_name' => 'Yao', 'phone' => '0707070707', 'city' => 'Bouaké'])], stopReason: 'tool_use'),
            new AiResponse('Je vous propose de créer Yao. Confirmez-vous ?'),
        ]);

        $res = $this->postJson('/api/v1/ai/conversations', ['message' => 'Ajoute Yao 0707070707 à Bouaké'])->assertCreated();

        // Rien n'est créé avant confirmation.
        $this->assertSame(0, Prospect::count());
        $res->assertJsonPath('messages.0.action.status', 'pending')
            ->assertJsonPath('messages.0.action.tool', 'create_prospect');
        $toolResult = collect(FakeProvider::$requests[1]->messages)->firstWhere('role', 'tool');
        $this->assertStringContainsString('PAS encore réalisée', $toolResult['content']);

        $actionId = $res->json('messages.0.id');
        $this->postJson("/api/v1/ai/actions/{$actionId}/confirm")
            ->assertOk()
            ->assertJsonPath('action.action.status', 'confirmed');

        $this->assertDatabaseHas('prospects', ['user_id' => $user->id, 'first_name' => 'Yao', 'city' => 'Bouaké']);

        // Une seconde confirmation est refusée.
        $this->postJson("/api/v1/ai/actions/{$actionId}/confirm")->assertStatus(409);
    }

    public function test_confirm_accepts_edited_input_and_cancel_changes_nothing(): void
    {
        $this->actingAsRole();
        FakeProvider::queue([
            new AiResponse(null, [
                new ToolCall('c1', 'create_prospect', ['first_name' => 'Yao', 'phone' => '0707070707']),
                new ToolCall('c2', 'create_prospect', ['first_name' => 'Adjoua', 'phone' => '0505050505']),
            ], stopReason: 'tool_use'),
            new AiResponse('Deux créations proposées.'),
        ]);
        $res = $this->postJson('/api/v1/ai/conversations', ['message' => 'Ajoute Yao et Adjoua'])->assertCreated();
        [$first, $second] = [$res->json('messages.0.id'), $res->json('messages.1.id')];

        $this->postJson("/api/v1/ai/actions/{$first}/confirm", ['input' => ['first_name' => 'Yao', 'last_name' => 'Kouassi', 'phone' => '0707070707']])->assertOk();
        $this->postJson("/api/v1/ai/actions/{$second}/cancel")->assertOk()->assertJsonPath('action.action.status', 'cancelled');

        $this->assertDatabaseHas('prospects', ['first_name' => 'Yao', 'last_name' => 'Kouassi']);
        $this->assertDatabaseMissing('prospects', ['first_name' => 'Adjoua']);
    }

    public function test_duplicate_prospect_is_refused_before_confirmation(): void
    {
        $user = $this->actingAsRole();
        $this->postJson('/api/v1/prospects', ['first_name' => 'Yao', 'phone' => '0707070707'])->assertCreated();

        FakeProvider::queue([
            new AiResponse(null, [new ToolCall('c1', 'create_prospect', ['first_name' => 'Yao', 'phone' => '+225 07 07 07 07 07'])], stopReason: 'tool_use'),
            new AiResponse('Ce contact existe déjà.'),
        ]);
        $this->postJson('/api/v1/ai/conversations', ['message' => 'Ajoute Yao'])->assertCreated();

        $this->assertSame(0, AiMessage::whereNotNull('pending_action')->count());
        $tool = collect(FakeProvider::$requests[1]->messages)->firstWhere('role', 'tool');
        $this->assertTrue($tool['is_error']);
        $this->assertStringContainsString('existe déjà', $tool['content']);
    }

    public function test_cannot_confirm_someone_elses_action(): void
    {
        $this->actingAsRole();
        FakeProvider::queue([
            new AiResponse(null, [new ToolCall('c1', 'create_prospect', ['first_name' => 'Yao', 'phone' => '0707070707'])], stopReason: 'tool_use'),
            new AiResponse('ok'),
        ]);
        $actionId = $this->postJson('/api/v1/ai/conversations', ['message' => 'x'])->json('messages.0.id');

        $this->actingAsRole();
        $this->postJson("/api/v1/ai/actions/{$actionId}/confirm")->assertNotFound();
        $this->assertSame(0, Prospect::count());
    }

    public function test_draft_message_refused_for_do_not_contact_prospect(): void
    {
        $user = $this->actingAsRole();
        $p = Prospect::factory()->for($user)->doNotContact()->create();
        FakeProvider::queue([
            new AiResponse(null, [new ToolCall('d1', 'draft_message', ['prospect_id' => $p->id, 'type' => 'follow_up_no_reply', 'tone' => 'friendly', 'body' => 'Bonjour'])], stopReason: 'tool_use'),
            new AiResponse('Impossible.'),
        ]);
        $this->postJson('/api/v1/ai/conversations', ['message' => 'Relance-le'])->assertCreated();

        $this->assertDatabaseCount('messages', 0);
        $tool = collect(FakeProvider::$requests[1]->messages)->firstWhere('role', 'tool');
        $this->assertStringContainsString('ne plus être contacté', $tool['content']);
    }

    // ---- Quotas et droits ---------------------------------------------------

    public function test_daily_quota_blocks_requests(): void
    {
        $user = $this->actingAsRole();
        AppSetting::create(['key' => 'ai.daily_requests_per_user', 'value' => 1]);
        FakeProvider::queue([new AiResponse('ok')]);
        $this->postJson('/api/v1/ai/conversations', ['message' => 'un'])->assertCreated();

        $this->postJson('/api/v1/ai/conversations', ['message' => 'deux'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'ai_quota_exceeded');
    }

    public function test_no_active_provider_returns_503(): void
    {
        $this->actingAsRole();
        AiProvider::query()->update(['is_active' => false]);
        $this->postJson('/api/v1/ai/conversations', ['message' => 'bonjour'])->assertStatus(503);
    }

    public function test_user_can_choose_active_provider_and_see_usage(): void
    {
        $user = $this->actingAsRole();
        $other = AiProvider::create(['name' => 'Autre', 'driver' => 'fake', 'model' => 'demo', 'is_active' => true]);
        $inactive = AiProvider::create(['name' => 'Inactif', 'driver' => 'fake', 'model' => 'demo', 'is_active' => false]);

        $this->getJson('/api/v1/ai/providers')->assertOk()->assertJsonCount(2, 'data')->assertJsonMissingPath('data.0.api_key');
        $this->putJson('/api/v1/ai/provider', ['ai_provider_id' => $inactive->id])->assertUnprocessable();
        $this->putJson('/api/v1/ai/provider', ['ai_provider_id' => $other->id])->assertOk();

        FakeProvider::queue([new AiResponse('ok')]);
        $this->postJson('/api/v1/ai/conversations', ['message' => 'x'])->assertCreated();
        $this->assertSame($other->id, AiUsageLog::first()->ai_provider_id);

        $this->getJson('/api/v1/ai/usage')->assertOk()->assertJsonPath('data.requests_today', 1);
    }

    // ---- Fonctions ponctuelles ---------------------------------------------

    public function test_generate_message_saves_draft_with_compliance_warnings(): void
    {
        $user = $this->actingAsRole();
        $p = Prospect::factory()->for($user)->create(['stage' => 'interested']);
        FakeProvider::queue([new AiResponse('Bonjour, ce gel guérit le diabète à 100 % !')]);

        $this->postJson('/api/v1/ai/messages/generate', ['prospect_id' => $p->id, 'type' => 'first_contact', 'tone' => 'friendly'])
            ->assertCreated()
            ->assertJsonPath('message.generated_by_ai', true)
            ->assertJsonPath('message.status.value', 'draft')
            ->assertJsonCount(3, 'compliance_warnings');

    }

    public function test_generate_message_refused_for_do_not_contact(): void
    {
        $user = $this->actingAsRole();
        $p = Prospect::factory()->for($user)->doNotContact()->create();
        $this->postJson('/api/v1/ai/messages/generate', ['prospect_id' => $p->id, 'type' => 'follow_up_no_reply', 'tone' => 'friendly'])
            ->assertUnprocessable();
        $this->assertSame(0, AiUsageLog::count());
    }

    public function test_qualify_returns_suggestion_without_applying(): void
    {
        $user = $this->actingAsRole();
        $p = Prospect::factory()->for($user)->create(['stage' => 'first_contact', 'interest_level' => null]);
        FakeProvider::queue([new AiResponse('```json
{"interest_level":"very_interested","suggested_stage":"presentation","reasons":["A demandé le prix"],"inferences":["Semble prêt"],"unknowns":["Budget"],"next_action":"Envoyer la présentation"}
```')]);

        $this->postJson("/api/v1/ai/prospects/{$p->id}/qualify")
            ->assertOk()
            ->assertJsonPath('data.interest_level.value', 'very_interested')
            ->assertJsonPath('data.suggested_stage.value', 'presentation')
            ->assertJsonPath('data.applied', false);

        $this->assertNull($p->fresh()->interest_level);
    }

    public function test_qualify_forbidden_on_other_users_prospect(): void
    {
        $this->actingAsRole();
        $p = Prospect::factory()->create();
        $this->postJson("/api/v1/ai/prospects/{$p->id}/qualify")->assertForbidden();
    }

    public function test_recommend_keeps_only_catalog_products(): void
    {
        $this->actingAsRole();
        $product = Product::factory()->for(ProductCategory::first(), 'category')->create(['name' => 'Aloe Vera Gel', 'is_available' => true]);
        FakeProvider::queue([new AiResponse(json_encode([
            'recommendations' => [
                ['product_id' => $product->id, 'reason' => 'Correspond au besoin de boisson quotidienne.'],
                ['product_id' => 99999, 'reason' => 'Produit inventé'],
            ],
            'note' => null,
        ]))]);

        $this->postJson('/api/v1/ai/products/recommend', ['needs' => 'boisson quotidienne'])
            ->assertOk()
            ->assertJsonCount(1, 'data.recommendations')
            ->assertJsonPath('data.recommendations.0.product.id', $product->id);
    }

    // ---- Administration des fournisseurs ---------------------------------

    public function test_admin_manages_providers_and_key_is_never_returned(): void
    {
        $this->actingAsRole(Role::Admin);

        $res = $this->postJson('/api/v1/admin/ai-providers', [
            'name' => 'Claude', 'driver' => 'anthropic', 'model' => 'claude-opus-5-5',
            'api_key' => 'sk-ant-secret-value', 'is_default' => true,
            'input_price_per_mtok' => 4, 'output_price_per_mtok' => 20,
        ])->assertCreated()->assertJsonPath('data.has_api_key', true);

        $this->assertStringNotContainsString('sk-ant-secret-value', $res->getContent());
        $id = $res->json('data.id');
        $this->assertNotSame('sk-ant-secret-value', \DB::table('ai_providers')->where('id', $id)->value('api_key'));
        $this->assertSame(1, AiProvider::where('is_default', true)->count());

        // Mise à jour sans clé : la clé existante est conservée.
        $this->putJson("/api/v1/admin/ai-providers/{$id}", ['model' => 'claude-sonnet-5-5', 'api_key' => ''])->assertOk();
        $this->assertSame('sk-ant-secret-value', AiProvider::find($id)->api_key);

        $this->getJson('/api/v1/admin/ai-providers')->assertOk()->assertDontSee('sk-ant-secret-value');
    }

    public function test_connection_test_with_fake_provider(): void
    {
        $this->actingAsRole(Role::Admin);
        $provider = AiProvider::first();
        FakeProvider::queue([new AiResponse('OK')]);
        $this->postJson("/api/v1/admin/ai-providers/{$provider->id}/test")->assertOk()->assertJsonPath('ok', true);
    }

    public function test_regular_user_cannot_configure_providers(): void
    {
        $this->actingAsRole(Role::SalesRep);
        $this->getJson('/api/v1/admin/ai-providers')->assertForbidden();
        $this->postJson('/api/v1/admin/ai-providers', ['name' => 'x', 'driver' => 'fake', 'model' => 'x'])->assertForbidden();
    }

    public function test_demo_mode_answers_with_real_tool(): void
    {
        $user = $this->actingAsRole();
        Prospect::factory()->for($user)->count(3)->create();

        $this->postJson('/api/v1/ai/conversations', ['message' => 'Montre mes prospects'])
            ->assertCreated()
            ->assertJsonPath('messages.0.tools_used.0', 'search_prospects');
        $this->assertStringContainsString('3 élément', AiMessage::where('role', 'assistant')->latest('id')->value('content'));
    }
}
