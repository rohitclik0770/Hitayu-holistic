<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyGraphqlClient
{
    public function __construct(
        private readonly ShopifyAdminTokenService $tokenService,
    ) {}

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function query(string $query, array $variables = []): array
    {
        $storeDomain = config('services.shopify.store_domain');
        $apiVersion = config('services.shopify.api_version', '2026-04');
        $token = $this->tokenService->accessToken();

        if (! is_string($storeDomain) || trim($storeDomain) === '') {
            throw new RuntimeException('Shopify store domain is required for Admin GraphQL requests.');
        }

        $response = Http::withHeaders([
            'X-Shopify-Access-Token' => $token['access_token'],
            'Content-Type' => 'application/json',
        ])->post(sprintf('https://%s/admin/api/%s/graphql.json', $this->normalizeStoreDomain($storeDomain), $apiVersion), [
            'query' => $query,
            'variables' => $variables,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Shopify Admin GraphQL request failed: '.$response->body());
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Shopify GraphQL returned an invalid response.');
        }

        if (! empty($payload['errors'])) {
            throw new RuntimeException('Shopify Admin GraphQL returned errors: '.json_encode($payload['errors'], JSON_THROW_ON_ERROR));
        }

        return $payload;
    }

    private function normalizeStoreDomain(string $storeDomain): string
    {
        $storeDomain = trim($storeDomain);

        if (! str_contains($storeDomain, '.')) {
            return $storeDomain.'.myshopify.com';
        }

        return $storeDomain;
    }
}
