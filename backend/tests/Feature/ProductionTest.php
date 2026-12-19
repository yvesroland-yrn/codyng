<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AppSetting;
use App\Models\DeviceToken;
use App\Models\Product;
use App\Models\Prospect;
use App\Models\ProspectReminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Mise en production : cron HTTP, notifications push FCM, préparation
 * automatique de la base et premier super administrateur.
 */
class ProductionTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'cron-secret-de-test-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    private function dueReminder(): ProspectReminder
    {
        $user = $this->makeUser(Role::SalesRep);
        $prospect = Prospect::factory()->for($user)->create(['stage' => 'interested', 'first_name' => 'Awa', 'last_name' => 'Koné']);

        return ProspectReminder::create(['prospect_id' => $prospect->id, 'user_id' => $user->id, 'due_at' => now()->subMinute()]);
    }

    // ---- Cron HTTP ----------------------------------------------------------

    public function test_cron_endpoint_requires_a_strong_secret(): void
    {
        config(['codyng.cron_secret' => null]);
        $this->getJson('/api/cron/run')->assertStatus(503);

        config(['codyng.cron_secret' => self::SECRET]);
        $this->getJson('/api/cron/run')->assertUnauthorized();
        $this->getJson('/api/cron/run', ['Authorization' => 'Bearer mauvais'])->assertUnauthorized();
    }

    public function test_cron_endpoint_notifies_due_reminders(): void
    {
        config(['codyng.cron_secret' => self::SECRET]);
        $reminder = $this->dueReminder();

        $this->getJson('/api/cron/run', ['Authorization' => 'Bearer '.self::SECRET])
            ->assertOk()->assertJsonPath('ok', true)
            ->assertJsonPath('results.codyng:notify-due-reminders.exit_code', 0);

        $this->assertNotNull($reminder->refresh()->notified_at);
        $this->assertSame(1, $reminder->user->notifications()->count());
    }

    // ---- Push FCM -----------------------------------------------------------

    private function fakeServiceAccount(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return base64_encode(json_encode([
            'type' => 'service_account',
            'project_id' => 'codyng-test',
            'client_email' => 'push@codyng-test.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));
    }

    public function test_push_is_sent_and_invalid_tokens_removed(): void
    {
        config(['codyng.fcm.credentials' => $this->fakeServiceAccount()]);
        $reminder = $this->dueReminder();
        DeviceToken::create(['user_id' => $reminder->user_id, 'token' => 'jeton-valide']);
        DeviceToken::create(['user_id' => $reminder->user_id, 'token' => 'jeton-perime']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function (Request $request) {
                return $request['message']['token'] === 'jeton-perime'
                    ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'projects/codyng-test/messages/1']);
            },
        ]);

        $this->artisan('codyng:notify-due-reminders')->assertSuccessful();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'fcm.googleapis.com/v1/projects/codyng-test/messages:send')
            && $r->hasHeader('Authorization', 'Bearer ya29.test')
            && $r['message']['notification']['title'] === 'Relance à faire'
            && str_contains($r['message']['notification']['body'], 'Awa Koné')
            && $r['message']['data']['reminder_id'] === (string) $reminder->id);
        $this->assertDatabaseHas('device_tokens', ['token' => 'jeton-valide']);
        $this->assertDatabaseMissing('device_tokens', ['token' => 'jeton-perime']);
        $this->assertSame(1, $reminder->user->notifications()->count());
    }

    public function test_without_firebase_only_database_notifications(): void
    {
        config(['codyng.fcm.credentials' => null]);
        Http::fake();
        $reminder = $this->dueReminder();
        DeviceToken::create(['user_id' => $reminder->user_id, 'token' => 'jeton']);

        $this->artisan('codyng:notify-due-reminders')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(1, $reminder->user->notifications()->count());
    }

    // ---- Préparation de la base ---------------------------------------------

    public function test_deploy_command_installs_once_and_bootstraps_super_admin(): void
    {
        config([
            'codyng.bootstrap_admin.email' => 'Patron@Example.ci',
            'codyng.bootstrap_admin.password' => 'MotDePasse2026',
            'codyng.bootstrap_admin.name' => 'Patron',
        ]);
        $this->app['env'] = 'production'; // pas de comptes de démonstration

        $this->artisan('codyng:deploy')->assertSuccessful();

        $this->assertTrue(AppSetting::whereNull('user_id')->where('key', 'deploy.installed_at')->exists());
        $this->assertGreaterThan(50, Product::count()); // catalogue officiel chargé
        $admin = User::where('email', 'patron@example.ci')->firstOrFail();
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue(Hash::check('MotDePasse2026', $admin->password));

        // Deuxième démarrage : rien à refaire, le mot de passe n'est pas réécrit.
        $admin->update(['password' => 'Nouveau2026xx']);
        $this->artisan('codyng:deploy')->assertSuccessful();
        $this->assertTrue(Hash::check('Nouveau2026xx', $admin->refresh()->password));
        $this->assertSame(1, User::role('super_admin')->count());
    }

    public function test_deploy_refuses_weak_bootstrap_password(): void
    {
        config(['codyng.bootstrap_admin.email' => 'a@example.ci', 'codyng.bootstrap_admin.password' => 'court']);

        $this->artisan('codyng:deploy')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['email' => 'a@example.ci']);
    }
}
