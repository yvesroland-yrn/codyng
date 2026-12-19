<?php

namespace App\Services\Push;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Client Firebase Cloud Messaging (API HTTP v1).
 *
 * Authentification par compte de service Google : un JWT signé avec la
 * clé privée du compte est échangé contre un jeton d'accès OAuth (mis en
 * cache 50 minutes). Aucune clé n'est journalisée.
 */
class FcmClient
{
    public const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public const SENT = 'sent';

    public const INVALID_TOKEN = 'invalid_token';

    public const FAILED = 'failed';

    /** @var array<string, mixed>|null */
    private ?array $credentials = null;

    public function isConfigured(): bool
    {
        return $this->credentials() !== null;
    }

    /**
     * Envoie une notification à un appareil.
     *
     * @param  array<string, scalar|null>  $data
     * @return self::SENT|self::INVALID_TOKEN|self::FAILED
     */
    public function send(string $deviceToken, string $title, string $body, array $data = []): string
    {
        $credentials = $this->credentials();
        if ($credentials === null) {
            return self::FAILED;
        }

        try {
            $response = Http::withToken($this->accessToken($credentials))
                ->timeout(10)
                ->post("https://fcm.googleapis.com/v1/projects/{$this->projectId($credentials)}/messages:send", [
                    'message' => [
                        'token' => $deviceToken,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => array_map(fn ($v) => (string) $v, array_filter($data, fn ($v) => $v !== null)),
                        'android' => [
                            'priority' => 'high',
                            'notification' => ['channel_id' => 'codyng_reminders'],
                        ],
                    ],
                ]);
        } catch (Throwable $e) {
            Log::warning('FCM : envoi impossible', ['error' => $e->getMessage()]);

            return self::FAILED;
        }

        if ($response->successful()) {
            return self::SENT;
        }

        $error = (string) $response->json('error.details.0.errorCode', $response->json('error.status', ''));
        if ($response->status() === 404 || in_array($error, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return self::INVALID_TOKEN;
        }
        Log::warning('FCM : réponse en erreur', ['status' => $response->status(), 'error' => $error]);

        return self::FAILED;
    }

    /** @param  array<string, mixed>  $credentials */
    private function accessToken(array $credentials): string
    {
        return Cache::remember('codyng:fcm:token:'.md5($credentials['client_email']), now()->addMinutes(50), function () use ($credentials) {
            $now = time();
            $tokenUri = $credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $assertion = JWT::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ], $credentials['private_key'], 'RS256');

            $response = Http::asForm()->timeout(10)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('Jeton Firebase refusé (HTTP '.$response->status().').');
            }

            return $token;
        });
    }

    /** @param  array<string, mixed>  $credentials */
    private function projectId(array $credentials): string
    {
        return (string) (config('codyng.fcm.project_id') ?: $credentials['project_id']);
    }

    /**
     * FIREBASE_CREDENTIALS : JSON du compte de service, brut ou encodé en base64.
     *
     * @return array<string, mixed>|null
     */
    private function credentials(): ?array
    {
        if ($this->credentials !== null) {
            return $this->credentials;
        }
        $raw = trim((string) config('codyng.fcm.credentials'));
        if ($raw === '') {
            return null;
        }
        if (! str_starts_with($raw, '{')) {
            $raw = (string) base64_decode($raw, true);
        }
        $json = json_decode($raw, true);
        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])
            || (empty($json['project_id']) && ! config('codyng.fcm.project_id'))) {
            Log::warning('FCM : FIREBASE_CREDENTIALS invalide (JSON de compte de service attendu).');

            return null;
        }

        return $this->credentials = $json;
    }
}
