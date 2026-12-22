<?php

namespace Tests\Feature;

use App\Ai\Data\AiResponse;
use App\Ai\Data\ToolCall;
use App\Ai\Providers\FakeProvider;
use App\Enums\OrderStatus;
use App\Enums\ReminderType;
use App\Enums\Role;
use App\Filament\Pages\AgentSettings;
use App\Filament\Pages\Inbox;
use App\Filament\Resources\CustomerOrders\Pages\ViewCustomerOrder;
use App\Filament\Resources\InboxChannels\Pages\CreateInboxChannel;
use App\Filament\Resources\InboxChannels\Pages\EditInboxChannel;
use App\Inbox\BusinessProfile;
use App\Inbox\Drivers\EmailDriver;
use App\Inbox\InboxService;
use App\Inbox\MailGateway;
use App\Models\AiProvider;
use App\Models\AiUsageLog;
use App\Models\CustomerOrder;
use App\Models\InboxChannel;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Product;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use App\Models\Sale;
use App\Models\User;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Agent client : Telegram, WhatsApp, e-mail, commandes, rendez-vous et boîte de réception. */
class CustomerAgentTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = '123456789:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    private User $owner;

    private int $messageId = 100;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
        FakeProvider::reset();
        AiProvider::create(['name' => 'Test', 'driver' => 'fake', 'model' => 'demo', 'is_active' => true, 'is_default' => true]);
        $this->owner = $this->makeUser(Role::Admin);
        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'codyng_bot']]),
            'api.telegram.org/*/sendMessage' => fn () => Http::response(['ok' => true, 'result' => ['message_id' => random_int(1000, 9999999)]]),
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
            'graph.facebook.com/*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out'.random_int(1, 9999999)]]]),
            'graph.facebook.com/*/subscribed_apps' => Http::response(['success' => true]),
            'graph.facebook.com/*' => Http::response(['display_phone_number' => '+225 07 00 00 00 00']),
        ]);
    }

    protected function tearDown(): void
    {
        FakeProvider::reset();
        parent::tearDown();
    }

    private function telegram(array $attributes = []): InboxChannel
    {
        return InboxChannel::create($attributes + ['user_id' => $this->owner->id, 'type' => 'telegram', 'name' => 'Robot',
            'credentials' => ['token' => self::TOKEN], 'auto_reply' => true, 'connected_at' => now()]);
    }

    private function whatsapp(): InboxChannel
    {
        return InboxChannel::create(['user_id' => $this->owner->id, 'type' => 'whatsapp', 'name' => 'WhatsApp', 'auto_reply' => true,
            'credentials' => ['phone_number_id' => '555', 'business_account_id' => '777', 'access_token' => 'tok', 'app_secret' => 'secret'],
            'connected_at' => now()]);
    }

    private function email(): InboxChannel
    {
        return InboxChannel::create(['user_id' => $this->owner->id, 'type' => 'email', 'name' => 'Boutique', 'connected_at' => now(),
            'credentials' => ['email' => 'boutique@example.ci', 'password' => 'x', 'imap_host' => 'imap.example.ci', 'smtp_host' => 'smtp.example.ci']]);
    }

    private function customerSays(InboxChannel $channel, string $text, array $message = [], ?int $id = null)
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', $channel->credential('webhook_secret'))
            ->postJson("/api/webhooks/telegram/{$channel->uuid}", ['message' => $message + [
                'message_id' => $id ?? $this->messageId++,
                'date' => now()->timestamp,
                'chat' => ['id' => 42, 'type' => 'private'],
                'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Awa', 'last_name' => 'Koné', 'username' => 'awak'],
                'text' => $text,
            ]]);
    }

    private function whatsappPost(InboxChannel $channel, array $value, string $secret = 'secret')
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['id' => '777', 'changes' => [[
            'field' => 'messages', 'value' => $value + ['metadata' => ['phone_number_id' => '555']],
        ]]]]]);

        return $this->call('POST', "/api/webhooks/whatsapp/{$channel->uuid}", server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret),
        ], content: $body);
    }

    private function tool(string $name, array $input = []): AiResponse
    {
        return new AiResponse(null, [new ToolCall("t_{$name}", $name, $input)], stopReason: 'tool_use');
    }

    /** Résultat du dernier outil transmis au modèle. */
    private function lastToolResult(): array
    {
        $message = collect(end(FakeProvider::$requests)->messages)->last(fn ($m) => $m['role'] === 'tool');

        return json_decode($message['content'], true);
    }

    private function assertTelegramSent(string $text): void
    {
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/sendMessage') && $r['text'] === $text && $r['chat_id'] == 42);
    }

    // ---- Telegram ----------------------------------------------------------

    public function test_telegram_customer_gets_an_answer_built_from_the_business_profile(): void
    {
        BusinessProfile::save(['business_name' => 'Boutique Awa', 'delivery_zones' => [['name' => 'Cocody', 'fee' => 1500]]]);
        $channel = $this->telegram();
        FakeProvider::queue([new AiResponse('Oui ! La livraison coûte **1 500 F CFA**. Souhaitez-vous passer commande ?')]);

        $this->customerSays($channel, 'Bonjour, livrez-vous à Cocody ?')->assertOk();

        $this->assertTelegramSent('Oui ! La livraison coûte 1 500 F CFA. Souhaitez-vous passer commande ?');
        $system = FakeProvider::$requests[0]->system;
        $this->assertStringContainsString('Boutique Awa', $system);
        $this->assertStringContainsString('Cocody : 1 500 F CFA', $system);

        $conversation = InboxConversation::sole();
        $this->assertSame(['Awa Koné', '@awak', 1], [$conversation->contact_name, $conversation->contact_handle, $conversation->unread_count]);
        $this->assertSame(['customer', 'agent'], $conversation->messages()->orderBy('id')->pluck('author')->all());
        $this->assertDatabaseHas('ai_usage_logs', ['feature' => 'customer_agent', 'user_id' => $this->owner->id]);
    }

    public function test_telegram_rejects_wrong_secret_and_ignores_groups_and_redelivery(): void
    {
        $channel = $this->telegram();
        $this->postJson("/api/webhooks/telegram/{$channel->uuid}", ['message' => []])->assertForbidden();
        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'faux')
            ->postJson("/api/webhooks/telegram/{$channel->uuid}", ['message' => []])->assertForbidden();

        $this->customerSays($channel, 'Salut le groupe', ['chat' => ['id' => -5, 'type' => 'group']])->assertOk();
        $this->assertSame(0, InboxMessage::count());

        FakeProvider::queue([new AiResponse('Bonjour !'), new AiResponse('Encore ?')]);
        $this->customerSays($channel, 'Bonjour', id: 7)->assertOk();
        $this->customerSays($channel, 'Bonjour', id: 7)->assertOk();
        $this->assertSame(2, InboxMessage::count());
        $this->assertCount(1, FakeProvider::$requests);
    }

    public function test_agent_stays_silent_when_auto_reply_is_off(): void
    {
        $channel = $this->telegram(['auto_reply' => false]);
        $this->customerSays($channel, 'Bonjour')->assertOk();

        $this->assertSame(1, InboxMessage::count());
        $this->assertNotNull(InboxMessage::sole()->processed_at);
        Http::assertNothingSent();
    }

    // ---- WhatsApp ----------------------------------------------------------

    public function test_whatsapp_verification_signature_and_reply(): void
    {
        $channel = $this->whatsapp();
        $url = "/api/webhooks/whatsapp/{$channel->uuid}";
        $this->get($url.'?hub.mode=subscribe&hub.challenge=abc123&hub.verify_token='.$channel->credential('webhook_secret'))
            ->assertOk()->assertContent('abc123');
        $this->get($url.'?hub.mode=subscribe&hub.challenge=abc123&hub.verify_token=faux')->assertForbidden();

        $value = [
            'contacts' => [['wa_id' => '2250700000001', 'user_id' => 'CI.999', 'profile' => ['name' => 'Koffi']]],
            'messages' => [['from' => '2250700000001', 'from_user_id' => 'CI.999', 'id' => 'wamid.1', 'timestamp' => (string) now()->timestamp,
                'type' => 'text', 'text' => ['body' => 'Bonjour']]],
        ];
        $this->whatsappPost($channel, $value, 'mauvais')->assertForbidden();
        FakeProvider::queue([new AiResponse('Bonjour Koffi !')]);
        $this->whatsappPost($channel, $value)->assertOk();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/555/messages') && $r['to'] === '2250700000001' && $r['text']['body'] === 'Bonjour Koffi !');
        $this->assertSame('+2250700000001', InboxConversation::sole()->contact_phone);

        // Un message pour un autre numéro du même compte Meta est ignoré.
        $this->whatsappPost($channel, ['metadata' => ['phone_number_id' => '999']] + $value)->assertOk();
        $this->assertSame(2, InboxMessage::count());
    }

    public function test_whatsapp_customer_with_hidden_number_is_answered_by_user_id(): void
    {
        $channel = $this->whatsapp();
        FakeProvider::queue([new AiResponse('Bonjour !')]);
        $this->whatsappPost($channel, [
            'contacts' => [['user_id' => 'CI.999', 'profile' => ['name' => 'Koffi', 'username' => 'koffi']]],
            'messages' => [['from_user_id' => 'CI.999', 'id' => 'wamid.2', 'timestamp' => (string) now()->timestamp, 'type' => 'audio']],
        ])->assertOk();

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/messages') && $r['recipient'] === 'CI.999' && ! isset($r['to']));
        $this->assertSame('[Message vocal]', InboxMessage::where('author', 'customer')->sole()->body);
        $this->assertNull(InboxConversation::sole()->contact_phone);
    }

    public function test_whatsapp_reply_is_blocked_after_24_hours_and_failed_status_is_recorded(): void
    {
        $channel = $this->whatsapp();
        $conversation = $channel->conversations()->create(['user_id' => $this->owner->id, 'external_id' => '2250700000001', 'last_inbound_at' => now()->subHours(25)]);
        $message = app(InboxService::class)->replyAsHuman($conversation, $this->owner, 'Bonjour');
        $this->assertSame('failed', $message->status);
        $this->assertTrue($conversation->refresh()->agent_enabled);
        Http::assertNothingSent();

        $sent = $conversation->messages()->create(['author' => 'agent', 'external_id' => 'wamid.9', 'body' => 'x', 'status' => 'sent']);
        $this->whatsappPost($channel, ['statuses' => [['id' => 'wamid.9', 'status' => 'failed', 'errors' => [['title' => 'Bloqué']]]]])->assertOk();
        $this->assertSame(['failed', 'Bloqué'], [$sent->refresh()->status, $sent->error]);
    }

    // ---- Produits et commandes ----------------------------------------------

    public function test_product_search_ignores_accents_and_falls_back_to_the_price_list(): void
    {
        Product::factory()->create(['name' => 'Gelée Aloès', 'price' => 12500]);
        Product::factory()->create(['name' => 'Savon', 'price' => 3000]);
        $channel = $this->telegram();

        FakeProvider::queue([$this->tool('search_products', ['query' => 'gelees']), new AiResponse('Voilà.')]);
        $this->customerSays($channel, 'La gelée ?');
        $this->assertSame(['Gelée Aloès', '12 500 F CFA'], [$this->lastToolResult()['produits'][0]['nom'], $this->lastToolResult()['produits'][0]['prix']]);
        $this->assertCount(1, $this->lastToolResult()['produits']);

        FakeProvider::queue([$this->tool('search_products', ['query' => 'voiture']), new AiResponse('Voilà.')]);
        $this->customerSays($channel, 'Une voiture ?');
        $this->assertCount(2, $this->lastToolResult()['catalogue']);
    }

    private function prepareInput(Product $product, array $extra = []): array
    {
        return $extra + ['items' => [['product_id' => $product->id, 'quantity' => 2]], 'customer_name' => 'Awa Koné', 'customer_phone' => '0707070707',
            'fulfilment' => 'delivery', 'delivery_zone' => 'cocody', 'delivery_address' => 'Rue des Jardins'];
    }

    public function test_order_needs_the_customers_own_yes_then_becomes_a_sale_when_delivered(): void
    {
        BusinessProfile::save(['delivery_zones' => [['name' => 'Cocody', 'fee' => 1500]]]);
        $product = Product::factory()->create(['price' => 10000]);
        $channel = $this->telegram();

        // Le modèle tente de valider sans attendre la réponse du client : refusé par le serveur.
        FakeProvider::queue([
            $this->tool('prepare_order', $this->prepareInput($product)),
            $this->tool('confirm_order'),
            new AiResponse('Total : 21 500 F CFA. Vous confirmez ?'),
        ]);
        $this->customerSays($channel, 'Je veux 2 gels à Cocody');
        $this->assertStringContainsString('pas encore répondu', $this->lastToolResult()['error']);
        $this->assertSame(OrderStatus::Draft, CustomerOrder::sole()->status);
        $this->assertSame(0, Prospect::count());

        FakeProvider::queue([$this->tool('confirm_order'), new AiResponse('C\'est noté !')]);
        $this->customerSays($channel, 'Oui');
        $order = CustomerOrder::sole();
        $this->assertSame(OrderStatus::New, $order->status);
        $this->assertSame(21500.0, $order->total);
        $prospect = Prospect::sole();
        $this->assertSame(['Awa', 'Koné', '+2250707070707'], [$prospect->first_name, $prospect->last_name, $prospect->phone_normalized]);
        $this->assertSame('new_order', $this->owner->notifications()->sole()->data['kind']);
        $this->assertSame(0, Sale::count());

        $this->actingAs($this->owner);
        Livewire::test(ViewCustomerOrder::class, ['record' => $order->id])->assertSee('Rue des Jardins')->callAction('deliver');
        $sale = Sale::sole();
        $this->assertSame([20000.0, $this->owner->id], [(float) $sale->total_amount, $sale->user_id]);
        $this->assertSame([OrderStatus::Delivered, $sale->id], [$order->refresh()->status, $order->sale_id]);
    }

    public function test_order_rejects_unknown_zone_unavailable_product_and_missing_phone(): void
    {
        BusinessProfile::save(['delivery_zones' => [['name' => 'Cocody', 'fee' => 1500]]]);
        $product = Product::factory()->create(['price' => 10000]);
        $soldOut = Product::factory()->create(['is_available' => false]);
        $channel = $this->telegram();

        foreach ([
            [$this->prepareInput($product, ['delivery_zone' => 'Paris']), 'Zones possibles : Cocody'],
            [$this->prepareInput($soldOut), 'rupture'],
            [$this->prepareInput($product, ['customer_phone' => null]), 'téléphone'],
        ] as [$input, $error]) {
            FakeProvider::queue([$this->tool('prepare_order', $input), new AiResponse('Une précision ?')]);
            $this->customerSays($channel, 'Je commande');
            $this->assertStringContainsString($error, $this->lastToolResult()['error']);
        }
        $this->assertSame(0, CustomerOrder::count());
    }

    // ---- Rendez-vous -------------------------------------------------------

    public function test_appointments_use_free_slots_only(): void
    {
        Carbon::setTestNow('2026-12-21 08:00:00'); // lundi
        BusinessProfile::save(['appointments_enabled' => true, 'appointment_days' => [1], 'appointment_start' => '09:00', 'appointment_end' => '11:00', 'appointment_minutes' => 60]);
        $channel = $this->telegram();
        $book = ['starts_at' => '2026-12-21 09:00', 'reason' => 'Conseil', 'customer_name' => 'Awa', 'customer_phone' => '0707070707'];

        FakeProvider::queue([$this->tool('book_appointment', $book), new AiResponse('C\'est réservé.')]);
        $this->customerSays($channel, 'Lundi 9 h');
        $this->assertSame('Rendez-vous enregistré.', $this->lastToolResult()['statut']);
        $reminder = ProspectReminder::sole();
        $this->assertSame([ReminderType::Meeting, '2026-12-21 09:00', 'ai'], [$reminder->type, $reminder->due_at->format('Y-m-d H:i'), $reminder->origin]);

        // Même créneau, puis horaire hors grille : refusés.
        foreach (['2026-12-21 09:00', '2026-12-21 11:00', '2026-12-22 09:00'] as $at) {
            FakeProvider::queue([$this->tool('book_appointment', ['starts_at' => $at] + $book), new AiResponse('Un autre créneau ?')]);
            $this->customerSays($channel, 'Encore');
            $this->assertStringContainsString('pas libre', $this->lastToolResult()['error']);
        }
        $this->assertSame(1, ProspectReminder::count());

        FakeProvider::queue([$this->tool('list_appointment_slots'), new AiResponse('Voici.')]);
        $this->customerSays($channel, 'Quels créneaux ?');
        $this->assertSame([['10:00']], array_values($this->lastToolResult()['creneaux_libres']));

        $this->actingAs($this->owner)->get('/admin/appointments')->assertOk()->assertSee('Conseil');
    }

    // ---- Garde-fous --------------------------------------------------------

    public function test_medical_claims_are_never_sent(): void
    {
        $channel = $this->telegram();
        FakeProvider::queue([new AiResponse('Ce gel guérit le diabète.'), new AiResponse('Je vous conseille de voir un médecin.')]);
        $this->customerSays($channel, 'Et pour le diabète ?');
        $this->assertTelegramSent('Je vous conseille de voir un médecin.');

        FakeProvider::queue([new AiResponse('Ce gel guérit le diabète.'), new AiResponse('Il soigne tout.')]);
        $this->customerSays($channel, 'Vraiment ?');
        $this->assertSame(0, InboxMessage::where('author', 'agent')->where('body', 'like', '%gel%')->count());
        $this->assertStringContainsString('pas des médicaments', InboxMessage::latest('id')->first()->body);
    }

    public function test_ai_failure_hands_over_once_and_warns_the_owner(): void
    {
        AiProvider::query()->delete();
        $channel = $this->telegram();
        $this->customerSays($channel, 'Bonjour')->assertOk();
        $this->customerSays($channel, 'Vous êtes là ?')->assertOk();

        $this->assertSame(1, InboxMessage::where('author', 'agent')->count());
        $conversation = InboxConversation::sole();
        $this->assertTrue($conversation->needs_human);
        $this->assertStringContainsString('fournisseur IA', $conversation->needs_human_reason);
        $this->assertSame(1, $this->owner->notifications()->count());
    }

    public function test_daily_reply_limit_and_separate_ai_quota(): void
    {
        config(['codyng.ai.customer_daily_replies_per_conversation' => 1, 'codyng.ai.daily_requests_per_user' => 1]);
        // Le quota personnel du responsable est épuisé : les clients sont quand même servis.
        AiUsageLog::create(['user_id' => $this->owner->id, 'feature' => 'chat', 'model' => 'x', 'status' => 'success']);
        $channel = $this->telegram();
        FakeProvider::queue([new AiResponse('Bonjour !'), new AiResponse('Deuxième')]);
        $this->customerSays($channel, 'Un');
        $this->customerSays($channel, 'Deux');

        $this->assertCount(1, FakeProvider::$requests);
        $this->assertStringContainsString('Limite de 1', InboxConversation::sole()->needs_human_reason);
    }

    public function test_interrupted_message_is_resumed_by_the_scheduled_task(): void
    {
        $channel = $this->telegram();
        $conversation = $channel->conversations()->create(['user_id' => $this->owner->id, 'external_id' => '42']);
        $conversation->messages()->create(['author' => 'customer', 'external_id' => 'in:1', 'body' => 'Allô ?', 'status' => 'received']);
        DB::table('inbox_messages')->update(['created_at' => now()->subMinutes(10)]);
        FakeProvider::queue([new AiResponse('Me voici !')]);

        $this->artisan('codyng:sync-inbox')->assertSuccessful();
        $this->assertTelegramSent('Me voici !');

        // Telegram livre de nouveau un message interrompu avant la réponse.
        $conversation->messages()->create(['author' => 'customer', 'external_id' => 'in:2', 'body' => 'Et là ?', 'status' => 'received']);
        FakeProvider::queue([new AiResponse('Toujours là !')]);
        $this->customerSays($channel, 'Et là ?', id: 2)->assertOk();
        $this->assertTelegramSent('Toujours là !');
    }

    // ---- E-mail --------------------------------------------------------------

    public function test_emails_are_grouped_without_newsletters_and_never_auto_answered(): void
    {
        $channel = $this->email();
        $mail = fn (string $from, string $extra = '', string $body = "Avez-vous du gel ?\r\n\r\nLe lun. 21 déc. 2026 à 10:00, Boutique <boutique@example.ci> a écrit :\r\n> Bonjour") => "From: {$from}\r\nTo: boutique@example.ci\r\nSubject: Question\r\nMessage-ID: <".md5($from).">\r\nDate: Mon, 21 Dec 2026 10:00:00 +0000\r\n{$extra}Content-Type: text/plain; charset=utf-8\r\n\r\n{$body}";
        $messages = [
            new FakeMessage(5, [], $mail('Mariam <mariam@example.com>')),
            new FakeMessage(6, [], $mail('Promo <promo@example.com>', "List-Unsubscribe: <https://x.test>\r\n")),
            new FakeMessage(7, [], $mail('no-reply@banque.com')),
        ];
        $driver = app(EmailDriver::class);
        $parsed = array_values(array_filter(array_map(fn ($m) => $driver->parse($channel, $m), $messages)));
        $this->assertCount(1, $parsed);
        $this->assertSame(['mariam@example.com', 'Mariam', 'Avez-vous du gel ?', 'Question'],
            [$parsed[0]->contactId, $parsed[0]->contactName, $parsed[0]->text, $parsed[0]->subject]);

        $conversation = app(InboxService::class)->receive($channel, $parsed[0]);
        app(InboxService::class)->answerPending($conversation);
        $this->assertSame(1, InboxMessage::count());
    }

    public function test_unreachable_mailbox_shows_a_clear_error_without_secrets(): void
    {
        $this->mock(MailGateway::class)->shouldReceive('mailbox')->andThrow(new \RuntimeException('LOGIN boutique@example.ci x'));
        $channel = $this->email();
        $this->assertSame(0, app(InboxService::class)->syncEmail($channel));
        $this->assertStringContainsString('Lecture de la boîte e-mail impossible', $channel->refresh()->last_error);
    }

    // ---- Administration ------------------------------------------------------

    public function test_channel_is_created_connected_and_its_secret_never_returned(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(CreateInboxChannel::class)
            ->fillForm(['type' => 'telegram', 'name' => 'Robot', 'credentials.token' => self::TOKEN, 'auto_reply' => true])
            ->call('create')->assertHasNoFormErrors()->assertNotified('Canal connecté');

        $channel = InboxChannel::sole();
        $this->assertSame(['@codyng_bot', self::TOKEN, 48], [$channel->address, $channel->credential('token'), strlen($channel->credential('webhook_secret'))]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/setWebhook') && $r['url'] === $channel->webhookUrl() && $r['secret_token'] === $channel->credential('webhook_secret'));
        $this->assertStringNotContainsString(self::TOKEN, DB::table('inbox_channels')->value('credentials'));

        $edit = Livewire::test(EditInboxChannel::class, ['record' => $channel->id]);
        $this->assertStringNotContainsString(self::TOKEN, $edit->html().json_encode($edit->instance()->data));
        $edit->fillForm(['name' => 'Renommé'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Renommé', self::TOKEN, 48], [$channel->refresh()->name, $channel->credential('token'), strlen($channel->credential('webhook_secret'))]);
    }

    public function test_human_reply_pauses_the_agent_until_it_is_given_back(): void
    {
        $channel = $this->telegram();
        FakeProvider::queue([$this->tool('request_human', ['reason' => 'Réclamation']), new AiResponse('Un conseiller vous répond ici.')]);
        $this->customerSays($channel, 'Je veux me plaindre');
        $conversation = InboxConversation::sole();
        $this->assertTrue($conversation->needs_human);

        $this->actingAs($this->owner);
        $page = Livewire::test(Inbox::class)->assertSee('Awa Koné')->call('open', $conversation->id)
            ->assertSee('Réclamation')->set('reply', 'Bonjour, je regarde.')->call('send')->assertHasNoErrors()->assertSet('reply', '');
        $this->assertTelegramSent('Bonjour, je regarde.');
        $this->assertSame([false, false, 0], [$conversation->refresh()->agent_enabled, $conversation->needs_human, $conversation->unread_count]);

        FakeProvider::queue([new AiResponse('Ne doit pas partir')]);
        $this->customerSays($channel, 'Merci');
        $this->assertCount(0, FakeProvider::$requests);

        $page->call('toggleAgent');
        FakeProvider::queue([new AiResponse('Avec plaisir !')]);
        $this->customerSays($channel, 'Autre question');
        $this->assertTelegramSent('Avec plaisir !');
        // Le modèle voit aussi ce que le conseiller a répondu.
        $this->assertStringContainsString('je regarde', json_encode(FakeProvider::$requests[0]->messages));
    }

    public function test_suggestion_never_has_writing_tools(): void
    {
        $channel = $this->telegram(['auto_reply' => false]);
        $this->customerSays($channel, 'Bonjour');
        FakeProvider::queue([new AiResponse('Bonjour, que puis-je faire ?')]);

        $this->actingAs($this->owner);
        Livewire::test(Inbox::class)->call('open', InboxConversation::sole()->id)->call('suggest')->assertSet('reply', 'Bonjour, que puis-je faire ?');
        $this->assertEqualsCanonicalizing(['search_products', 'list_my_orders', 'list_appointment_slots'], array_column(FakeProvider::$requests[0]->tools, 'name'));
        Http::assertNothingSent();
    }

    public function test_inbox_is_scoped_to_the_team_and_protected(): void
    {
        $conversation = $this->telegram()->conversations()->create(['user_id' => $this->owner->id, 'external_id' => '42', 'contact_name' => 'Secret Client']);
        $this->actingAs($this->makeUser(Role::SalesManager));
        Livewire::test(Inbox::class)->assertDontSee('Secret Client')->call('open', $conversation->id)->assertDontSee('Secret Client');
        $this->get('/admin/agent')->assertForbidden();
        $this->get('/admin/inbox-channels')->assertForbidden();

        $this->actingAs($this->makeUser(Role::SalesRep));
        $this->post('/admin/inbox/sync')->assertForbidden();
    }

    public function test_agent_settings_are_saved(): void
    {
        $this->actingAs($this->owner);
        Livewire::test(AgentSettings::class)
            ->fillForm(['business_name' => 'Boutique Awa', 'delivery_zones' => [['name' => 'Cocody', 'fee' => 1500]]])
            ->call('save')->assertHasNoFormErrors()->assertNotified('Agent mis à jour');

        $profile = BusinessProfile::load();
        $this->assertSame('Boutique Awa', $profile->get('business_name'));
        $this->assertEquals(1500, $profile->deliveryZone('COCODY')['fee']);
        foreach (['inbox', 'agent', 'inbox-channels', 'inbox-channels/create', 'customer-orders', 'appointments'] as $page) {
            $this->get("/admin/{$page}")->assertOk();
        }
    }

    public function test_erasing_a_prospect_erases_its_conversation(): void
    {
        $prospect = Prospect::factory()->for($this->owner)->create();
        $conversation = $this->telegram()->conversations()->create(['user_id' => $this->owner->id, 'external_id' => '42', 'prospect_id' => $prospect->id]);
        $conversation->messages()->create(['author' => 'customer', 'body' => 'x', 'status' => 'received']);
        $prospect->forceDelete();

        $this->assertSame([0, 0], [InboxConversation::count(), InboxMessage::count()]);
    }
}
