<?php

namespace Tests\Feature;

use App\Enums\ReminderStatus;
use App\Enums\Role;
use App\Models\Campaign;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use App\Models\Sale;
use App\Notifications\ReminderDueNotification;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    private function product(?float $price = 15000): Product
    {
        return Product::factory()->for(ProductCategory::first(), 'category')->create(['price' => $price]);
    }

    // ---- Relances -----------------------------------------------------------

    public function test_schedule_and_complete_reminder_with_next_follow_up(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'interested', 'next_follow_up_at' => null]);

        $id = $this->postJson('/api/v1/reminders', [
            'prospect_id' => $prospect->id, 'due_at' => now()->addDay()->toIso8601String(), 'note' => 'Rappeler',
        ])->assertCreated()->json('data.id');
        $this->assertNotNull($prospect->fresh()->next_follow_up_at);

        $this->postJson("/api/v1/reminders/{$id}/complete", [
            'summary' => 'A demandé la fiche produit',
            'next_due_at' => now()->addDays(3)->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.status.value', 'done');

        $this->assertSame(1, $prospect->reminders()->where('status', 'pending')->count());
        $this->assertNotNull($prospect->fresh()->last_contacted_at);
        $this->getJson('/api/v1/reminders')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/reminders/calendar?month='.now()->addDays(3)->format('Y-m'))->assertOk();
    }

    public function test_reminder_refused_for_prospect_who_opted_out(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->doNotContact()->create();

        $this->postJson('/api/v1/reminders', ['prospect_id' => $prospect->id, 'due_at' => now()->addDay()->toIso8601String()])
            ->assertUnprocessable()->assertJsonValidationErrors('prospect');
    }

    public function test_suggestions_explain_reason_and_skip_opted_out(): void
    {
        $user = $this->actingAsRole();
        $p = Prospect::factory()->for($user)->create(['stage' => 'presentation', 'last_contacted_at' => now()->subDays(4), 'next_follow_up_at' => null]);
        Prospect::factory()->for($user)->doNotContact()->create(['stage' => 'presentation', 'last_contacted_at' => now()->subDays(10)]);
        Prospect::factory()->for($user)->create(['stage' => 'presentation', 'last_contacted_at' => now()->subDay()]);

        $data = $this->getJson('/api/v1/reminders/suggestions')->assertOk()->json('data');
        $this->assertCount(1, $data);
        $this->assertSame($p->id, $data[0]['prospect']['id']);
        $this->assertStringContainsString('il y a 4 jours', $data[0]['reason']);
    }

    public function test_due_reminders_command_notifies_and_suspends_opted_out(): void
    {
        Notification::fake();
        $user = $this->makeUser();
        $ok = Prospect::factory()->for($user)->create(['stage' => 'interested']);
        $blocked = Prospect::factory()->for($user)->create(['stage' => 'interested']);
        $r1 = ProspectReminder::create(['prospect_id' => $ok->id, 'user_id' => $user->id, 'due_at' => now()->subMinute()]);
        $r2 = ProspectReminder::create(['prospect_id' => $blocked->id, 'user_id' => $user->id, 'due_at' => now()->subMinute()]);
        $blocked->update(['do_not_contact' => true]);

        $this->artisan('codyng:notify-due-reminders')->assertSuccessful();

        Notification::assertSentTo($user, ReminderDueNotification::class, fn ($n) => $n->reminder->id === $r1->id);
        $this->assertNotNull($r1->fresh()->notified_at);
        $this->assertSame(ReminderStatus::Suspended, $r2->fresh()->status);
    }

    // ---- Ventes ------------------------------------------------------------

    public function test_sale_to_prospect_converts_to_customer(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'negotiation']);
        $product = $this->product(12000);

        $this->postJson('/api/v1/sales', [
            'prospect_id' => $prospect->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.total_amount', 24000);

        $prospect->refresh();
        $this->assertNotNull($prospect->customer_id);
        $this->assertSame('won', $prospect->stage->value);
        $this->getJson('/api/v1/customers')->assertJsonCount(1, 'data')->assertJsonPath('data.0.total_spent', 24000);
    }

    public function test_sale_requires_price_when_catalog_has_none(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create();
        $product = $this->product(null);

        $this->postJson('/api/v1/sales', ['prospect_id' => $prospect->id, 'items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_price');

        $this->postJson('/api/v1/sales', ['prospect_id' => $prospect->id, 'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 9000]]])
            ->assertCreated();
    }

    public function test_cannot_record_sale_on_someone_elses_prospect(): void
    {
        $other = Prospect::factory()->for($this->makeUser())->create();
        $this->actingAsRole();

        $this->postJson('/api/v1/sales', ['prospect_id' => $other->id, 'items' => [['product_id' => $this->product()->id, 'quantity' => 1]]])
            ->assertForbidden();
    }

    // ---- Campagnes ---------------------------------------------------------

    public function test_campaign_targets_contactable_prospects_and_computes_conversion(): void
    {
        $user = $this->actingAsRole();
        $product = $this->product(10000);
        [$a, $b] = Prospect::factory()->count(2)->for($user)->create(['stage' => 'interested'])->all();
        $optedOut = Prospect::factory()->for($user)->doNotContact()->create();

        $id = $this->postJson('/api/v1/campaigns', [
            'name' => 'Campagne Aloe Vera', 'objective' => '10 nouveaux clients', 'product_ids' => [$product->id],
        ])->assertCreated()->json('data.id');

        $this->postJson("/api/v1/campaigns/{$id}/prospects", ['prospect_ids' => [$a->id, $b->id, $optedOut->id]])
            ->assertOk()->assertJsonPath('added', 2)->assertJsonCount(1, 'skipped');

        $this->postJson('/api/v1/sales', [
            'prospect_id' => $a->id, 'campaign_id' => $id, 'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated();

        $this->getJson("/api/v1/campaigns/{$id}")->assertOk()
            ->assertJsonPath('results.targeted', 2)
            ->assertJsonPath('results.converted', 1)
            ->assertJsonPath('results.conversion_rate', 50)
            ->assertJsonPath('results.revenue', 10000);
    }

    // ---- Messages et WhatsApp ---------------------------------------------

    public function test_message_whatsapp_flow(): void
    {
        $this->seed(MessageTemplateSeeder::class);
        $user = $this->actingAsRole(Role::User, ['name' => 'Aya Koné']);
        $prospect = Prospect::factory()->for($user)->create(['first_name' => 'Adjoua', 'city' => 'Bouaké', 'phone' => '0707123456', 'phone_normalized' => '+2250707123456', 'stage' => 'interested', 'last_contacted_at' => null]);
        $template = \App\Models\MessageTemplate::where('type', 'first_contact')->first();

        $body = $this->postJson('/api/v1/messages/render-template', ['template_id' => $template->id, 'prospect_id' => $prospect->id])
            ->assertOk()->json('body');
        $this->assertStringContainsString('Bonjour Adjoua, je suis Aya Koné', $body);
        $this->assertStringContainsString('Bouaké', $body);

        $msgId = $this->postJson('/api/v1/messages', [
            'prospect_id' => $prospect->id, 'type' => 'first_contact', 'tone' => 'natural', 'body' => $body,
        ])->assertCreated()->json('data.id');

        $url = $this->postJson("/api/v1/messages/{$msgId}/whatsapp-link")->assertOk()->json('url');
        $this->assertStringStartsWith('https://wa.me/2250707123456?text=Bonjour%20Adjoua', $url);

        $this->patchJson("/api/v1/messages/{$msgId}/status", ['status' => 'sent_confirmed'])
            ->assertOk()->assertJsonPath('data.status.value', 'sent_confirmed');
        $this->assertNotNull($prospect->fresh()->last_contacted_at);
    }

    public function test_no_message_or_whatsapp_link_for_opted_out_prospect(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->doNotContact()->create();

        $this->postJson('/api/v1/messages', ['prospect_id' => $prospect->id, 'type' => 'loyalty', 'tone' => 'friendly', 'body' => 'x'])
            ->assertUnprocessable();
        $this->postJson("/api/v1/prospects/{$prospect->id}/whatsapp-link")->assertUnprocessable();
    }

    // ---- Dashboard et rapports --------------------------------------------

    public function test_dashboard_uses_real_data_and_briefing(): void
    {
        $user = $this->actingAsRole(Role::User, ['name' => 'Aya Koné']);
        Prospect::factory()->count(3)->for($user)->create(['stage' => 'new', 'interest_level' => null]);
        $hot = Prospect::factory()->for($user)->create(['stage' => 'interested', 'interest_level' => 'very_interested']);
        ProspectReminder::create(['prospect_id' => $hot->id, 'user_id' => $user->id, 'due_at' => now()->subHour()]);
        Prospect::factory()->for($this->makeUser())->count(5)->create(); // autre utilisateur : ignoré

        $res = $this->getJson('/api/v1/dashboard?period=month')->assertOk();
        $res->assertJsonPath('kpis.prospects_total', 4)
            ->assertJsonPath('kpis.to_contact', 3)
            ->assertJsonPath('kpis.very_interested', 1)
            ->assertJsonPath('kpis.follow_ups_due', 1)
            ->assertJsonPath('kpis.revenue', 0)
            ->assertJsonPath('briefing.text', "Bonjour Aya ! Aujourd'hui, vous avez 3 prospects à contacter, 1 relance en attente et 1 prospect très intéressé.");
        $this->assertCount(9, $res->json('charts.pipeline'));
        $this->assertCount(now()->daysInMonth, $res->json('charts.prospects_by_day'));
    }

    public function test_reports_period_products_and_team_access(): void
    {
        $user = $this->actingAsRole();
        $product = $this->product(5000);
        $prospect = Prospect::factory()->for($user)->create();
        $this->postJson('/api/v1/sales', ['prospect_id' => $prospect->id, 'items' => [['product_id' => $product->id, 'quantity' => 3]]])->assertCreated();

        $this->getJson('/api/v1/reports/period?period=month')->assertOk()
            ->assertJsonPath('current.sales_count', 1)
            ->assertJsonPath('current.revenue', 15000)
            ->assertJsonPath('top_products.0.quantity', 3);
        $this->getJson('/api/v1/reports/team')->assertForbidden();

        $manager = $this->makeUser(Role::SalesManager);
        $user->update(['manager_id' => $manager->id]);
        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/reports/team')->assertOk()->assertJsonCount(2, 'data');
    }

    // ---- Notifications et données personnelles ----------------------------

    public function test_notifications_and_device_registration(): void
    {
        $user = $this->actingAsRole();
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'interested']);
        $r = ProspectReminder::create(['prospect_id' => $prospect->id, 'user_id' => $user->id, 'due_at' => now()]);
        $user->notify(new ReminderDueNotification($r->load('prospect')));

        $id = $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('unread_count', 1)->json('data.0.id');
        $this->postJson("/api/v1/notifications/{$id}/read")->assertOk();
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);

        $this->postJson('/api/v1/devices', ['token' => 'fcm-token-123'])->assertCreated();
        $this->assertDatabaseHas('device_tokens', ['user_id' => $user->id, 'token' => 'fcm-token-123']);
    }

    public function test_privacy_export_and_account_deletion(): void
    {
        $user = $this->actingAsRole(Role::User, ['password' => 'Secret123']);
        Prospect::factory()->count(2)->for($user)->create();

        $this->getJson('/api/v1/privacy/export')->assertOk()->assertJsonCount(2, 'prospects');

        $this->deleteJson('/api/v1/auth/me', ['password' => 'mauvais', 'confirm' => true])->assertUnprocessable();
        $this->deleteJson('/api/v1/auth/me', ['password' => 'Secret123', 'confirm' => true])->assertOk();

        $this->assertSame(0, Prospect::withTrashed()->where('user_id', $user->id)->count());
        $this->assertSoftDeleted('users', ['id' => $user->id, 'email' => "deleted-{$user->id}@codyng.invalid"]);
    }
}
