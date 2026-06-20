<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyAdminTokenService
{
    /**
     * @return array{access_token: string, source: string, generated_at: string|null, refresh_at: string|null, expires_at: string|null}
     */
    public function accessToken(bool $forceRefresh = false): array
    {
        $configuredToken = $this->stringConfig('admin_access_token');

        if ($configuredToken !== '' && ! $forceRefresh) {
            return [
                'access_token' => $configuredToken,
                'source' => 'env',
                'generated_at' => null,
                'refresh_at' => null,
                'expires_at' => null,
            ];
        }

        $cached = $this->readCachedToken();

        if (! $forceRefresh && $cached !== null && ! $this->shouldRefresh($cached)) {
            return $cached + ['source' => 'cache'];
        }

        return $this->refreshAccessToken() + ['source' => 'shopify'];
    }

    /**
     * @return array<string, mixed>
     */
    public function refreshAccessToken(): array
    {
        $storeDomain = $this->storeDomain();
        $clientId = $this->stringConfig('admin_client_id');
        $clientSecret = $this->stringConfig('admin_client_secret');
        $sessionToken = $this->stringConfig('admin_session_token');
        $grantType = $this->stringConfig('admin_grant_type');

        if ($clientId === '' || $clientSecret === '' || $grantType === '') {
            throw new RuntimeException('Shopify Admin client id, client secret and grant type are required.');
        }

        $payload = [
            'grant_type' => $grantType,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ];

        if ($grantType === 'urn:ietf:params:oauth:grant-type:token-exchange') {
            if ($sessionToken === '') {
                throw new RuntimeException('SHOPIFY_ADMIN_SESSION_TOKEN is required for Shopify token exchange.');
            }

            $payload['subject_token'] = $sessionToken;
            $payload['subject_token_type'] = $this->stringConfig('admin_subject_token_type');
            $payload['requested_token_type'] = $this->stringConfig('admin_requested_token_type');
        }

        $request = Http::asForm()->acceptJson();

        if ($sessionToken !== '') {
            $request = $request->withToken($sessionToken);
        }

        $response = $request->post("https://{$storeDomain}/admin/oauth/access_token", $payload);

        if ($response->failed()) {
            throw new RuntimeException('Shopify Admin token request failed with HTTP '.$response->status().': '.$this->sanitizeResponseBody($response->body()));
        }

        $body = $response->json();

        if (! is_array($body) || ! isset($body['access_token']) || ! is_scalar($body['access_token'])) {
            throw new RuntimeException('Shopify Admin token response did not include an access token.');
        }

        $generatedAt = now();
        $expiresAt = $this->expiresAt($generatedAt, $body['expires_in'] ?? null);
        $refreshAt = $this->refreshAt($generatedAt, $expiresAt);

        $token = [
            'access_token' => (string) $body['access_token'],
            'token_type' => isset($body['token_type']) && is_scalar($body['token_type']) ? (string) $body['token_type'] : 'Bearer',
            'scope' => isset($body['scope']) && is_scalar($body['scope']) ? (string) $body['scope'] : null,
            'generated_at' => $generatedAt->toIso8601String(),
            'refresh_at' => $refreshAt->toIso8601String(),
            'expires_at' => $expiresAt?->toIso8601String(),
        ];

        $this->writeCachedToken($token);

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    public function status(): array
    {
        $token = $this->readCachedToken();

        if ($token === null) {
            return ['cached' => false];
        }

        return [
            'cached' => true,
            'token_preview' => $this->preview((string) $token['access_token']),
            'generated_at' => $token['generated_at'] ?? null,
            'refresh_at' => $token['refresh_at'] ?? null,
            'expires_at' => $token['expires_at'] ?? null,
            'needs_refresh' => $this->shouldRefresh($token),
            'path' => $this->cachePath(),
        ];
    }

    private function storeDomain(): string
    {
        $storeDomain = $this->stringConfig('store_domain');

        if ($storeDomain === '') {
            throw new RuntimeException('SHOPIFY_STORE_DOMAIN is required.');
        }

        if (! str_contains($storeDomain, '.')) {
            return $storeDomain.'.myshopify.com';
        }

        return $storeDomain;
    }

    /**
     * @return array{access_token: string, generated_at: string|null, refresh_at: string|null, expires_at: string|null}|null
     */
    private function readCachedToken(): ?array
    {
        $path = $this->cachePath();

        if (! File::exists($path)) {
            return null;
        }

        $data = json_decode((string) File::get($path), true);

        if (! is_array($data) || ! isset($data['access_token']) || ! is_scalar($data['access_token'])) {
            return null;
        }

        return [
            'access_token' => (string) $data['access_token'],
            'generated_at' => isset($data['generated_at']) && is_scalar($data['generated_at']) ? (string) $data['generated_at'] : null,
            'refresh_at' => isset($data['refresh_at']) && is_scalar($data['refresh_at']) ? (string) $data['refresh_at'] : null,
            'expires_at' => isset($data['expires_at']) && is_scalar($data['expires_at']) ? (string) $data['expires_at'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $token
     */
    private function writeCachedToken(array $token): void
    {
        $path = $this->cachePath();
        File::ensureDirectoryExists(dirname($path), 0755, true);
        File::put($path, json_encode($token, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $token
     */
    private function shouldRefresh(array $token): bool
    {
        if (! isset($token['refresh_at']) || ! is_scalar($token['refresh_at'])) {
            return true;
        }

        return now()->greaterThanOrEqualTo(Carbon::parse((string) $token['refresh_at']));
    }

    private function expiresAt(Carbon $generatedAt, mixed $expiresIn): ?Carbon
    {
        if (! is_numeric($expiresIn) || (int) $expiresIn <= 0) {
            return null;
        }

        return $generatedAt->copy()->addSeconds((int) $expiresIn);
    }

    private function refreshAt(Carbon $generatedAt, ?Carbon $expiresAt): Carbon
    {
        $refreshAfter = max(60, (int) config('services.shopify.admin_token_refresh_after', 36000));
        $margin = max(0, (int) config('services.shopify.admin_token_refresh_margin', 300));
        $scheduled = $generatedAt->copy()->addSeconds(max(60, $refreshAfter - $margin));

        if ($expiresAt === null) {
            return $scheduled;
        }

        return $scheduled->min($expiresAt->copy()->subSeconds($margin));
    }

    private function stringConfig(string $key): string
    {
        $value = config('services.shopify.'.$key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function cachePath(): string
    {
        $path = $this->stringConfig('admin_token_cache_path');

        return $path !== '' ? $path : storage_path('app/private/shopify/admin-token.json');
    }

    private function preview(string $token): string
    {
        if (strlen($token) <= 10) {
            return str_repeat('*', strlen($token));
        }

        return substr($token, 0, 4).'...'.substr($token, -4);
    }

    private function sanitizeResponseBody(string $body): string
    {
        return preg_replace('/("access_token"\s*:\s*")[^"]+(")/i', '$1***$2', $body) ?? '';
    }
}
