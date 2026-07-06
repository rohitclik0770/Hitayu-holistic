<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class ShiprocketProductCommercialBackfillService
{
    public function __construct(private readonly ShiprocketApiClient $client) {}

    /**
     * @return array{checked: int, updated: int, skipped: int}
     */
    public function backfillFromRecentOrders(?int $limit = null): array
    {
        if (! $this->enabled() || ! $this->client->configured()) {
            return ['checked' => 0, 'updated' => 0, 'skipped' => 0];
        }

        $limit ??= (int) app(IntegrationSettingsService::class)->value('product_catalog', 'shiprocket_backfill_order_limit', '50');
        $limit = max(1, min($limit, 100));

        try {
            $response = $this->client->orders([
                'page' => 1,
                'per_page' => $limit,
                'sort' => 'DESC',
                'sort_by' => 'id',
            ]);
        } catch (Throwable) {
            return ['checked' => 0, 'updated' => 0, 'skipped' => 0];
        }

        $result = ['checked' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($this->arrayList(data_get($response, 'data', [])) as $order) {
            foreach ($this->arrayList(data_get($order, 'products', data_get($order, 'others.order_items', []))) as $item) {
                $result['checked']++;

                if ($this->applyProductCommercials($item)) {
                    $result['updated']++;
                } else {
                    $result['skipped']++;
                }
            }
        }

        $this->backfillFromLocalOrderReferences($result, $limit);

        return $result;
    }

    private function enabled(): bool
    {
        return app(IntegrationSettingsService::class)->enabled('product_catalog', 'shiprocket_hsn_backfill_enabled', true);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function applyProductCommercials(array $item): bool
    {
        $sku = $this->stringValue(Arr::get($item, 'channel_sku', Arr::get($item, 'sku')));
        $hsnCode = $this->stringValue(Arr::get($item, 'hsn'));
        $gstRate = $this->decimalValue(Arr::get($item, 'tax_percentage', Arr::get($item, 'tax')));

        if ($sku === '' || ($hsnCode === '' && $gstRate === null)) {
            return false;
        }

        $variants = ProductVariant::query()
            ->with('product')
            ->where('sku', $sku)
            ->get();

        if ($variants->isEmpty()) {
            return false;
        }

        foreach ($variants as $variant) {
            $values = [];

            if ($hsnCode !== '') {
                $values['hsn_code'] = $hsnCode;
            }

            if ($gstRate !== null) {
                $values['gst_rate'] = $gstRate;
            }

            if ($values !== []) {
                $variant->forceFill($values)->save();
            }

            if ($variant->product instanceof Product) {
                $productValues = [];

                if ($hsnCode !== '' && blank($variant->product->hsn_code)) {
                    $productValues['hsn_code'] = $hsnCode;
                }

                if ($productValues !== []) {
                    $variant->product->forceFill($productValues)->save();
                }
            }
        }

        return true;
    }

    /**
     * @param  array{checked: int, updated: int, skipped: int}  $result
     */
    private function backfillFromLocalOrderReferences(array &$result, int $limit): void
    {
        $references = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
            ->whereNotNull('orders.order_number')
            ->where(function ($query): void {
                $query
                    ->whereNull('product_variants.hsn_code')
                    ->orWhere('product_variants.hsn_code', '');
            })
            ->whereNotNull('order_items.sku')
            ->orderByDesc('order_items.id')
            ->limit($limit)
            ->pluck('orders.order_number')
            ->map(fn (string $reference): string => ltrim($reference, "# \t\n\r\0\x0B"))
            ->filter()
            ->unique()
            ->values();

        foreach ($references as $reference) {
            try {
                $response = $this->client->orders(['search' => $reference, 'per_page' => 5]);
            } catch (Throwable) {
                continue;
            }

            foreach ($this->arrayList(data_get($response, 'data', [])) as $order) {
                foreach ($this->arrayList(data_get($order, 'products', data_get($order, 'others.order_items', []))) as $item) {
                    $result['checked']++;

                    if ($this->applyProductCommercials($item)) {
                        $result['updated']++;
                    } else {
                        $result['skipped']++;
                    }
                }
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function arrayList(mixed $value): array
    {
        if (! is_iterable($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (is_array($item)) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function stringValue(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function decimalValue(mixed $value): ?float
    {
        return is_numeric($value) ? round((float) $value, 2) : null;
    }
}
