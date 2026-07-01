<?php

namespace App\Services;

use App\Models\EcommerceChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class EcommerceChannelService
{
    /**
     * @return Collection<int, EcommerceChannel>
     */
    public function activeOptions(): Collection
    {
        return EcommerceChannel::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function selectedId(Request $request): ?int
    {
        $value = $request->input('channel_id');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function resolveForShopifyPayload(array $payload, ?array $headers = null): ?EcommerceChannel
    {
        $domain = $this->domainFromHeaders($headers)
            ?: $this->normalizedDomain(Arr::get($payload, 'shop_domain'))
            ?: $this->normalizedDomain(Arr::get($payload, 'shop.myshopify_domain'));

        if ($domain === null && $headers === null) {
            $domain = $this->normalizedDomain(config('services.shopify.store_domain'));
        }

        $externalId = $this->stringValue(
            Arr::get($payload, 'channel_id')
                ?: Arr::get($payload, 'shiprocket_channel_id')
                ?: Arr::get($payload, 'raw_channel_id')
        );

        if ($externalId !== '') {
            $channel = EcommerceChannel::query()
                ->where('provider', 'shopify')
                ->where('external_channel_id', $externalId)
                ->first();

            if ($channel instanceof EcommerceChannel) {
                return $channel;
            }
        }

        if ($domain !== null) {
            if ($channel = $this->findByDomain($domain)) {
                return $channel;
            }

            return EcommerceChannel::firstOrCreate(
                ['provider' => 'shopify', 'store_domain' => $domain],
                [
                    'code' => $this->uniqueCode($domain),
                    'name' => $this->nameFromDomain($domain),
                    'external_channel_id' => $externalId !== '' ? $externalId : null,
                    'is_active' => true,
                ]
            );
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $shiprocketOrder
     */
    public function resolveForShiprocketOrder(array $shiprocketOrder): ?EcommerceChannel
    {
        $externalId = $this->stringValue(
            Arr::get($shiprocketOrder, 'channel_id')
                ?: Arr::get($shiprocketOrder, 'channel.id')
                ?: Arr::get($shiprocketOrder, 'channel')
        );

        if ($externalId === '') {
            return null;
        }

        return EcommerceChannel::query()
            ->where('external_channel_id', $externalId)
            ->first();
    }

    /**
     * @param  array<string, mixed>|null  $headers
     */
    private function domainFromHeaders(?array $headers): ?string
    {
        if (! is_array($headers)) {
            return null;
        }

        $value = Arr::get($headers, 'x-shopify-shop-domain.0')
            ?: Arr::get($headers, 'X-Shopify-Shop-Domain.0')
            ?: Arr::get($headers, 'x-shopify-shop-domain')
            ?: Arr::get($headers, 'X-Shopify-Shop-Domain');

        if (is_array($value)) {
            $value = reset($value);
        }

        return $this->normalizedDomain($value);
    }

    private function normalizedDomain(mixed $value): ?string
    {
        $domain = $this->stringValue($value);

        if ($domain === '') {
            return null;
        }

        $domain = Str::of($domain)
            ->lower()
            ->replace(['https://', 'http://'], '')
            ->before('/')
            ->trim()
            ->toString();

        return $domain !== '' ? $domain : null;
    }

    private function findByDomain(string $domain): ?EcommerceChannel
    {
        $channel = EcommerceChannel::query()
            ->where('provider', 'shopify')
            ->where('store_domain', $domain)
            ->first();

        if ($channel instanceof EcommerceChannel) {
            return $channel;
        }

        return EcommerceChannel::query()
            ->where('provider', 'shopify')
            ->get()
            ->first(function (EcommerceChannel $channel) use ($domain): bool {
                $aliases = is_array($channel->domain_aliases) ? $channel->domain_aliases : [];

                return in_array($domain, array_filter(array_map(fn (mixed $alias): ?string => $this->normalizedDomain($alias), $aliases)), true);
            });
    }

    private function nameFromDomain(string $domain): string
    {
        return Str::of($domain)->before('.')->replace(['-', '_'], ' ')->title()->toString();
    }

    private function uniqueCode(string $domain): string
    {
        $base = Str::slug(Str::before($domain, '.')) ?: 'shopify';
        $code = $base;
        $counter = 2;

        while (EcommerceChannel::query()->where('code', $code)->exists()) {
            $code = $base.'-'.$counter;
            $counter++;
        }

        return $code;
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
