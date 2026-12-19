<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Authentification par jeton Sanctum pour l'application mobile.
 */
class AuthController extends Controller
{
    /** Tentatives de connexion autorisées par minute (e-mail + IP). */
    private const MAX_LOGIN_ATTEMPTS = 5;

    public function __construct(private readonly ActivityLogger $logger) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->string('name')->trim(),
            'email' => Str::lower($request->string('email')),
            'phone' => $request->input('phone'),
            'password' => $request->input('password'),
        ]);
        $user->assignRole(Role::User->value);
        $this->logger->log('auth.registered', $user, [], $user);

        return $this->tokenResponse($user, $request->input('device_name'), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $email = Str::lower($request->string('email'));
        $key = 'login:'.$email.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'email' => "Trop de tentatives. Réessayez dans {$seconds} secondes.",
            ])->status(429);
        }

        $user = User::where('email', $email)->first();

        if (! $user || ! Hash::check($request->input('password'), $user->password)) {
            RateLimiter::hit($key, 60);
            $this->logger->log('auth.failed', null, ['email' => $email], $user);
            throw ValidationException::withMessages(['email' => 'Identifiants incorrects.']);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Ce compte est désactivé. Contactez votre administrateur.'])->status(403);
        }

        RateLimiter::clear($key);
        $user->forceFill(['last_login_at' => now()])->save();
        $this->logger->log('auth.login', $user, ['device' => $request->input('device_name')], $user);

        return $this->tokenResponse($user, $request->input('device_name'));
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('roles'));
    }

    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $data = $request->safe()->except(['current_password', 'password_confirmation']);
        $user->fill($data)->save();

        if ($request->filled('password')) {
            // Changer de mot de passe révoque les autres appareils.
            $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();
            $this->logger->log('auth.password_changed', $user, [], $user);
        }

        return new UserResource($user->load('roles'));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();
        $this->logger->log('auth.logout_all', $request->user());

        return response()->json(['message' => 'Tous les appareils ont été déconnectés.']);
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        $token = $user->createToken(mb_substr($deviceName, 0, 120), ['*'], now()->addDays(60));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => new UserResource($user->load('roles')),
        ], $status);
    }
}
