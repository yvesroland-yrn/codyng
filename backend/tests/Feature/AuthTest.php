<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedReference();
    }

    public function test_register_creates_user_with_user_role_and_returns_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Aya Kouassi',
            'email' => 'Aya@Example.com',
            'password' => 'MotDePasse1',
            'password_confirmation' => 'MotDePasse1',
            'device_name' => 'Pixel 7',
            'accept_terms' => true,
        ]);

        $response->assertCreated()->assertJsonStructure(['token', 'user' => ['id', 'email', 'roles', 'permissions']]);
        $user = User::where('email', 'aya@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole(Role::User->value));
        $this->assertNotEquals('MotDePasse1', $user->password, 'Le mot de passe doit être haché.');
    }

    public function test_register_rejects_weak_password_and_missing_terms(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'X', 'email' => 'x@example.com',
            'password' => 'abc', 'password_confirmation' => 'abc', 'device_name' => 'p',
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'accept_terms']);
    }

    public function test_login_returns_token_and_logs_activity(): void
    {
        $user = $this->makeUser(Role::SalesRep, ['email' => 'koffi@example.com', 'password' => 'Secret123']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'koffi@example.com', 'password' => 'Secret123', 'device_name' => 'tel',
        ])->assertOk()->assertJsonPath('user.id', $user->id);

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertTrue(ActivityLog::where('action', 'auth.login')->where('user_id', $user->id)->exists());
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $this->makeUser(Role::User, ['email' => 'a@example.com', 'password' => 'Secret123']);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'faux', 'device_name' => 't'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'Secret123', 'device_name' => 't'])
            ->assertStatus(429);
    }

    public function test_inactive_user_cannot_login_or_use_token(): void
    {
        $user = $this->makeUser(Role::User, ['email' => 'off@example.com', 'password' => 'Secret123', 'is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['email' => 'off@example.com', 'password' => 'Secret123', 'device_name' => 't'])
            ->assertForbidden();

        $token = $user->createToken('t')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_logout_revokes_current_token(): void
    {
        $user = $this->makeUser();
        $token = $user->createToken('t')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_protected_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/prospects')->assertUnauthorized();
    }
}
