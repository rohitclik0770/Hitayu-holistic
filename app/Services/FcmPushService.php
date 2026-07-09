<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class FcmPushService
{
    private const TOKEN_CACHE_KEY = 'firebase_fcm_access_token';

    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    // Every call here runs synchronously inside the webhook request (no queue
    // worker on shared hosting), so a hung/unreachable Google endpoint must
    // not be allowed to stall that request beyond a few seconds.
    private const REQUEST_TIMEOUT_SECONDS = 5;

    private const CONNECT_TIMEOUT_SECONDS = 3;

    /**
     * Talks to Google's OAuth2 token endpoint and the FCM v1 REST API directly
     * over HTTP (no gRPC, no queue) so this works unmodified on shared hosting
     * where only plain PHP-FPM requests and Composer's HTTP-based packages are
     * available and background queue workers cannot be relied on.
     */
    public function isConfigured(): bool
    {
        $credentialsPath = (string) config('services.firebase.credentials_path');

        return (bool) config('services.firebase.project_id') && $credentialsPath !== '' && is_readable($credentialsPath);
    }

    /**
     * @param  array{title: string, body: string, url?: string, data?: array<string, string>}  $payload
     * @return 'sent'|'invalid'|'error'
     */
    public function sendToToken(string $token, array $payload): string
    {
        if (! $this->isConfigured()) {
            return 'error';
        }

        $accessToken = $this->accessToken();

        if (! $accessToken) {
            return 'error';
        }

        $projectId = config('services.firebase.project_id');

        try {
            $response = Http::withToken($accessToken)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                    'message' => array_filter([
                        'token' => $token,
                        'notification' => [
                            'title' => $payload['title'],
                            'body' => $payload['body'],
                        ],
                        'data' => array_map('strval', $payload['data'] ?? []),
                        'webpush' => isset($payload['url']) ? [
                            'fcm_options' => ['link' => $payload['url']],
                        ] : null,
                    ]),
                ]);
        } catch (Throwable $e) {
            Log::warning('FCM push request could not be sent.', ['exception' => $e->getMessage()]);

            return 'error';
        }

        if ($response->successful()) {
            return 'sent';
        }

        $status = $response->json('error.status');

        if (in_array($status, ['NOT_FOUND', 'UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            return 'invalid';
        }

        Log::warning('FCM push request failed', [
            'status_code' => $response->status(),
            'body' => $response->json(),
        ]);

        return 'error';
    }

    private function accessToken(): ?string
    {
        return Cache::remember(self::TOKEN_CACHE_KEY, 3000, function (): ?string {
            $credentialsPath = (string) config('services.firebase.credentials_path');

            if (! is_readable($credentialsPath)) {
                return null;
            }

            $credentials = json_decode((string) file_get_contents($credentialsPath), true);

            if (! is_array($credentials) || empty($credentials['client_email']) || empty($credentials['private_key'])) {
                Log::error('Firebase service account file is missing client_email/private_key.');

                return null;
            }

            $now = time();

            $jwt = JWT::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ], $credentials['private_key'], 'RS256');

            try {
                $response = Http::asForm()
                    ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                    ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                    ->post(self::TOKEN_URL, [
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                        'assertion' => $jwt,
                    ]);
            } catch (Throwable $e) {
                Log::error('Failed to reach Google OAuth token endpoint.', ['exception' => $e->getMessage()]);

                return null;
            }

            if (! $response->successful()) {
                Log::error('Failed to obtain FCM access token.', ['body' => $response->body()]);

                return null;
            }

            return $response->json('access_token');
        });
    }
}
