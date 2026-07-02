<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryDashboardService
{
    public function __construct(private readonly EcommerceChannelService $channelService) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $channelId = $this->channelService->selectedId($request);
        $filters = [
            'channel_id' => $channelId,
            'search' => trim((string) $request->string('search')),
            'stock_state' => trim((string) $request->string('stock_state')),
        ];

        $variants = $this->variantQuery($filters)->get();
        $inventoryRows = $this->withInventoryPosition($variants);
        $stats = $this->stats($inventoryRows);

        if ($filters['stock_state'] !== '') {
            $inventoryRows = $inventoryRows
                ->filter(fn (ProductVariant $variant): bool => $variant->inventory_state === $filters['stock_state'])
                ->values();
        }

        return [
            'stats' => $stats,
            'filters' => $filters,
            'channelOptions' => $this->channelService->activeOptions(),
            'selectedChannelId' => $channelId,
            'inventoryRows' => $this->paginate($inventoryRows, $request),
            'channelBreakdown' => $this->channelBreakdown(),
            'recentMovements' => $this->recentMovements($channelId),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function variantQuery(array $filters)
    {
        return ProductVariant::query()
            ->with(['product', 'channel'])
            ->whereHas('product')
            ->when($filters['channel_id'], fn ($query, int $channelId) => $query->where('channel_id', $channelId))
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function ($query) use ($search): void {
                    $query
                        ->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('shopify_variant_id', 'like', "%{$search}%")
                        ->orWhereHas('product', function ($query) use ($search): void {
                            $query
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('sku', 'like', "%{$search}%")
                                ->orWhere('vendor', 'like', "%{$search}%")
                                ->orWhere('product_type', 'like', "%{$search}%");
                        });
                });
            })
            ->latest('updated_at');
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return Collection<int, ProductVariant>
     */
    private function withInventoryPosition(Collection $variants): Collection
    {
        $variantIds = $variants->pluck('id')->all();
        $ledgerTotals = $this->ledgerTotals($variantIds);
        $reservedTotals = $this->reservedTotals($variantIds);
        $committedTotals = $this->committedTotals($variantIds);

        return $variants->map(function (ProductVariant $variant) use ($ledgerTotals, $reservedTotals, $committedTotals): ProductVariant {
            $shopifyQuantity = $this->integerOrNull(data_get($variant->meta, 'quantity_available'));
            $ledgerQuantity = (int) ($ledgerTotals[$variant->id] ?? 0);
            $reservedQuantity = (int) ($reservedTotals[$variant->id] ?? 0);
            $committedQuantity = (int) ($committedTotals[$variant->id] ?? 0);
            $baseQuantity = $shopifyQuantity ?? $ledgerQuantity;
            $availableQuantity = max(0, $baseQuantity - $reservedQuantity);
            $state = $this->stockState($availableQuantity, $reservedQuantity);

            $variant->setAttribute('shopify_quantity', $shopifyQuantity);
            $variant->setAttribute('ledger_quantity', $ledgerQuantity);
            $variant->setAttribute('reserved_quantity', $reservedQuantity);
            $variant->setAttribute('committed_quantity', $committedQuantity);
            $variant->setAttribute('available_quantity', $availableQuantity);
            $variant->setAttribute('inventory_state', $state);

            return $variant;
        });
    }

    /**
     * @param  array<int, int>  $variantIds
     * @return array<int, int>
     */
    private function ledgerTotals(array $variantIds): array
    {
        if ($variantIds === [] || ! Schema::hasTable('stock_ledgers')) {
            return [];
        }

        return DB::table('stock_ledgers')
            ->select('product_variant_id', DB::raw('COALESCE(SUM(quantity_delta), 0) as quantity'))
            ->whereIn('product_variant_id', $variantIds)
            ->groupBy('product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * @param  array<int, int>  $variantIds
     * @return array<int, int>
     */
    private function reservedTotals(array $variantIds): array
    {
        if ($variantIds === [] || ! Schema::hasTable('stock_reservations')) {
            return [];
        }

        return DB::table('stock_reservations')
            ->select('product_variant_id', DB::raw('COALESCE(SUM(quantity), 0) as quantity'))
            ->whereIn('product_variant_id', $variantIds)
            ->where('status', 'reserved')
            ->groupBy('product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * @param  array<int, int>  $variantIds
     * @return array<int, int>
     */
    private function committedTotals(array $variantIds): array
    {
        if ($variantIds === [] || ! Schema::hasTable('order_items') || ! Schema::hasTable('orders')) {
            return [];
        }

        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->select('order_items.product_variant_id', DB::raw('COALESCE(SUM(order_items.quantity), 0) as quantity'))
            ->whereIn('order_items.product_variant_id', $variantIds)
            ->whereNotIn('orders.status', [
                OrderStatus::Delivered->value,
                OrderStatus::Cancelled->value,
                OrderStatus::Refunded->value,
            ])
            ->groupBy('order_items.product_variant_id')
            ->pluck('quantity', 'product_variant_id')
            ->map(fn ($quantity): int => (int) $quantity)
            ->all();
    }

    /**
     * @param  Collection<int, ProductVariant>  $rows
     * @return array<string, int|float>
     */
    private function stats(Collection $rows): array
    {
        return [
            'total_skus' => $rows->count(),
            'available_units' => (int) $rows->sum('available_quantity'),
            'reserved_units' => (int) $rows->sum('reserved_quantity'),
            'committed_units' => (int) $rows->sum('committed_quantity'),
            'low_stock_skus' => $rows->whereIn('inventory_state', ['critical', 'low'])->count(),
            'inventory_value' => (float) $rows->sum(fn (ProductVariant $variant): float => (float) $variant->price * (int) $variant->available_quantity),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function channelBreakdown(): Collection
    {
        $rows = $this->withInventoryPosition(
            ProductVariant::query()->with(['product', 'channel'])->whereHas('product')->get()
        );

        return $rows
            ->groupBy(fn (ProductVariant $variant): string => (string) ($variant->channel_id ?: 0))
            ->map(function (Collection $variants): array {
                /** @var ProductVariant|null $first */
                $first = $variants->first();

                return [
                    'channel' => $first?->channel?->displayName() ?? 'Unassigned',
                    'skus' => $variants->count(),
                    'available' => (int) $variants->sum('available_quantity'),
                    'reserved' => (int) $variants->sum('reserved_quantity'),
                    'low' => $variants->whereIn('inventory_state', ['critical', 'low'])->count(),
                    'value' => (float) $variants->sum(fn (ProductVariant $variant): float => (float) $variant->price * (int) $variant->available_quantity),
                ];
            })
            ->sortByDesc('available')
            ->values();
    }

    /**
     * @return Collection<int, object>
     */
    private function recentMovements(?int $channelId): Collection
    {
        if (! Schema::hasTable('stock_ledgers')) {
            return collect();
        }

        return DB::table('stock_ledgers')
            ->join('product_variants', 'product_variants.id', '=', 'stock_ledgers.product_variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_ledgers.warehouse_id')
            ->leftJoin('ecommerce_channels', 'ecommerce_channels.id', '=', 'product_variants.channel_id')
            ->select([
                'stock_ledgers.movement_type',
                'stock_ledgers.quantity_delta',
                'stock_ledgers.balance_after',
                'stock_ledgers.note',
                'stock_ledgers.created_at',
                'products.name as product_name',
                'product_variants.name as variant_name',
                'product_variants.sku',
                'warehouses.name as warehouse_name',
                'ecommerce_channels.name as channel_name',
                'ecommerce_channels.code as channel_code',
            ])
            ->when($channelId, fn ($query, int $channelId) => $query->where('product_variants.channel_id', $channelId))
            ->latest('stock_ledgers.created_at')
            ->limit(8)
            ->get();
    }

    /**
     * @param  Collection<int, ProductVariant>  $rows
     * @return LengthAwarePaginator<int, ProductVariant>
     */
    private function paginate(Collection $rows, Request $request): LengthAwarePaginator
    {
        $perPage = 25;
        $page = max(1, (int) $request->integer('page', 1));

        return new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );
    }

    private function stockState(int $availableQuantity, int $reservedQuantity): string
    {
        if ($availableQuantity <= 0) {
            return 'critical';
        }

        if ($availableQuantity <= 10) {
            return 'low';
        }

        if ($reservedQuantity > 0) {
            return 'reserved';
        }

        if ($availableQuantity >= 100) {
            return 'surplus';
        }

        return 'healthy';
    }

    private function integerOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
