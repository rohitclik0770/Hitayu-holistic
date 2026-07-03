<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyAdminRestClient
{
    public function __construct(
        private readonly ShopifyAdminTokenService $tokenService,
    ) {}

    /**
     * @param  array<string, mixed>  $query
     * @return array{body: array<string, mixed>, next_page_info: string|null}
     */
    public function get(string $path, array $query = [], bool $forceTokenRefresh = false): array
    {
        return $this->getForDomain($this->storeDomain(), $path, $query, $forceTokenRefresh);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array{body: array<string, mixed>, next_page_info: string|null}
     */
    public function getForDomain(string $storeDomain, string $path, array $query = [], bool $forceTokenRefresh = false): array
    {
        $storeDomain = $this->normalizedStoreDomain($storeDomain);
        $apiVersion = $this->apiVersion();
        $token = $this->tokenService->accessToken($forceTokenRefresh);
        $path = ltrim($path, '/');

        $response = Http::acceptJson()
            ->withHeaders(['X-Shopify-Access-Token' => $token['access_token']])
            ->get("https://{$storeDomain}/admin/api/{$apiVersion}/{$path}", $query);

        if ($response->failed()) {
            throw new RuntimeException('Shopify Admin API request failed with HTTP '.$response->status().': '.$response->body());
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new RuntimeException('Shopify Admin API returned an invalid response.');
        }

        return [
            'body' => $body,
            'next_page_info' => $this->nextPageInfo((string) $response->header('Link')),
        ];
    }

    private function storeDomain(): string
    {
        $storeDomain = config('services.shopify.store_domain');
        $storeDomain = is_scalar($storeDomain) ? trim((string) $storeDomain) : '';

        if ($storeDomain === '') {
            throw new RuntimeException('SHOPIFY_STORE_DOMAIN is required.');
        }

        return $this->normalizedStoreDomain($storeDomain);
    }

    private function normalizedStoreDomain(string $storeDomain): string
    {
        $storeDomain = trim($storeDomain);

        if ($storeDomain === '') {
            throw new RuntimeException('SHOPIFY_STORE_DOMAIN is required.');
        }

        return str_contains($storeDomain, '.') ? $storeDomain : $storeDomain.'.myshopify.com';
    }

    private function apiVersion(): string
    {
        $apiVersion = config('services.shopify.api_version', '2026-04');

        return is_scalar($apiVersion) && trim((string) $apiVersion) !== '' ? trim((string) $apiVersion) : '2026-04';
    }

    private function nextPageInfo(string $linkHeader): ?string
    {
        if ($linkHeader === '') {
            return null;
        }

        foreach (explode(',', $linkHeader) as $link) {
            if (! str_contains($link, 'rel="next"')) {
                continue;
            }

            if (preg_match('/[?&]page_info=([^&>]+)/', $link, $matches) === 1) {
                return urldecode($matches[1]);
            }
        }

        return null;
    }
}
