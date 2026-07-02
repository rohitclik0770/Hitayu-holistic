<?php

namespace App\Services;

use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

class InventoryService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request, string $segment, ?int $channelId = null): array
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'status' => $request->string('status')->toString(),
        ];

        $variants = ProductVariant::query()
            ->with(['channel', 'product.channel'])
            ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('product', function (Builder $query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%");
                        });
                });
            })
            ->orderByDesc('updated_at')
            ->get();

        $variantIds = $variants->pluck('id');
        $ledgerBalances = $this->ledgerBalances($variantIds);
        $reservedQuantities = $this->reservedQuantities($variantIds);

        $stockRows = $variants
            ->map(function (ProductVariant $variant) use ($ledgerBalances, $reservedQuantities): array {
                $shopifyAvailable = (int) data_get($variant->meta, 'quantity_available', 0);
                $hasLedger = $ledgerBalances->has($variant->id);
                $onHand = $hasLedger ? (int) $ledgerBalances[$variant->id] : $shopifyAvailable;
                $reserved = (int) ($reservedQuantities[$variant->id] ?? 0);
                $available = $onHand - $reserved;

                return [
                    'variant' => $variant,
                    'product' => $variant->product,
                    'channel' => $variant->channel ?: $variant->product?->channel,
                    'sku' => $variant->sku ?: $variant->product?->sku,
                    'shopify_available' => $shopifyAvailable,
                    'on_hand' => $onHand,
                    'reserved' => $reserved,
                    'available_to_promise' => $available,
                    'stock_status' => $this->stockStatus($available),
                ];
            })
            ->filter(fn (array $row): bool => $filters['status'] === '' || $row['stock_status'] === $filters['status'])
            ->values();

        return [
            'segment' => $segment,
            'filters' => $filters,
            'selectedChannelId' => $channelId,
            'stats' => $this->stats($stockRows),
            'stockRows' => $stockRows,
            'recentMovements' => $this->recentMovements($channelId),
        ];
    }

    /**
     * @param  Collection<int, int>  $variantIds
     * @return Collection<int, int>
     */
    private function ledgerBalances(Collection $variantIds): Collection
    {
        if ($variantIds->isEmpty()) {
            return collect();
        }

        return DB::table('stock_ledgers')
            ->select('product_variant_id', DB::raw('SUM(quantity_delta) as balance'))
            ->whereIn('product_variant_id', $variantIds)
            ->groupBy('product_variant_id')
            ->pluck('balance', 'product_variant_id')
            ->map(fn ($balance): int => (int) $balance);
    }

    /**
     * @param  Collection<int, int>  $variantIds
     * @return Collection<int, int>
     */
    private function reservedQuantities(Collection $variantIds): Collection
    {
        if ($variantIds->isEmpty()) {
            return collect();
        }

        return DB::table('stock_reservations')
            ->select('product_variant_id', DB::raw('SUM(quantity) as quantity'))
            ->whereIn('product_variant_id', $variantIds)
            ->where('status', 'reserved')
            ->groupBy('product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($quantity): int => (int) $quantity);
    }

    private function stockStatus(int $available): string
    {
        if ($available <= 0) {
            return 'out';
        }

        if ($available <= 5) {
            return 'low';
        }

        return 'healthy';
    }

    /**
     * @param  Collection<int, mixed>  $stockRows
     * @return array<string, int>
     */
    private function stats(Collection $stockRows): array
    {
        return [
            'products' => $stockRows->pluck('product.id')->filter()->unique()->count(),
            'variants' => $stockRows->count(),
            'on_hand' => (int) $stockRows->sum('on_hand'),
            'reserved' => (int) $stockRows->sum('reserved'),
            'available' => (int) $stockRows->sum('available_to_promise'),
            'low_stock' => $stockRows->where('stock_status', 'low')->count(),
            'out_of_stock' => $stockRows->where('stock_status', 'out')->count(),
        ];
    }

    /**
     * @return Collection<int, stdClass>
     */
    private function recentMovements(?int $channelId = null): Collection
    {
        return DB::table('stock_ledgers')
            ->leftJoin('product_variants', 'product_variants.id', '=', 'stock_ledgers.product_variant_id')
            ->leftJoin('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_ledgers.warehouse_id')
            ->leftJoin('orders', 'orders.id', '=', 'stock_ledgers.order_id')
            ->leftJoin('users', 'users.id', '=', 'stock_ledgers.created_by')
            ->when($channelId, fn ($query, int $channelId) => $query->where('product_variants.channel_id', $channelId))
            ->select(
                'stock_ledgers.*',
                'products.name as product_name',
                'product_variants.name as variant_name',
                'product_variants.sku as variant_sku',
                'product_variants.channel_id',
                'warehouses.name as warehouse_name',
                'orders.order_number',
                'users.name as user_name'
            )
            ->latest('stock_ledgers.created_at')
            ->limit(50)
            ->get();
    }
}
