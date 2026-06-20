<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class ShopifyGraphqlClient
{
    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function query(string $query, array $variables = []): array
    {
        $storeDomain = config('services.shopify.store_domain');
        $accessToken = config('services.shopify.storefront_access_token');
        $apiVersion = config('services.shopify.api_version', '2026-04');

        if (! is_string($storeDomain) || $storeDomain === '' || ! is_string($accessToken) || $accessToken === '') {
            throw new RuntimeException('Shopify store domain and Storefront access token are required for product sync.');
        }

        $response = Http::withHeaders([
            'X-Shopify-Storefront-Access-Token' => $accessToken,
            'Content-Type' => 'application/json',
        ])->post(sprintf('https://%s/api/%s/graphql.json', $this->normalizeStoreDomain($storeDomain), $apiVersion), [
            'query' => $query,
            'variables' => $variables,
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Shopify GraphQL request failed: '.$response->body());
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new RuntimeException('Shopify GraphQL returned an invalid response.');
        }

        if (! empty($payload['errors'])) {
            throw new RuntimeException('Shopify GraphQL returned errors: '.json_encode($payload['errors'], JSON_THROW_ON_ERROR));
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
