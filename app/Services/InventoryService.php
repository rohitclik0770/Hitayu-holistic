<?php

namespace App\Services;

use App\Models\ProductVariant;
use App\Models\StockAudit;
use App\Models\StockAuditItem;
use App\Models\StockLedger;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class InventoryService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request, string $segment): array
    {
        $filters = [
            'search' => trim($request->string('search')->toString()),
            'status' => $request->string('status')->toString(),
            'source_channel' => $request->string('source_channel')->toString(),
        ];

        $variants = ProductVariant::query()
            ->with(['channel', 'product.channel', 'warehouseStocks.warehouse'])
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

        $stockRows = $variants
            ->map(function (ProductVariant $variant): array {
                $available = $variant->available_stock;

                return [
                    'variant' => $variant,
                    'product' => $variant->product,
                    'sku' => $variant->sku ?: $variant->product?->sku,
                    'total_stock' => (int) $variant->total_stock,
                    'reserved_stock' => (int) $variant->reserved_stock,
                    'out_stock' => (int) $variant->out_stock,
                    'available_stock' => $available,
                    'stock_status' => $this->stockStatus($available),
                    'warehouses' => $variant->warehouseStocks,
                ];
            })
            ->filter(fn (array $row): bool => $filters['status'] === '' || $row['stock_status'] === $filters['status'])
            ->values();

        return [
            'segment' => $segment,
            'filters' => $filters,
            'stats' => $this->stats($stockRows),
            'stockRows' => $stockRows,
            'stockLedgerRows' => $this->stockLedgerRows($filters),
            'stockLedgerSources' => $this->stockLedgerSources(),
            'warehouseRows' => $this->warehouseRows(),
            'stockAuditRows' => $this->stockAuditRows(),
            'activeStockAudit' => $this->activeStockAudit($request),
            'activeStockAuditItems' => $this->activeStockAuditItems($request),
        ];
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
            'total' => (int) $stockRows->sum('total_stock'),
            'reserved' => (int) $stockRows->sum('reserved_stock'),
            'out' => (int) $stockRows->sum('out_stock'),
            'available' => (int) $stockRows->sum('available_stock'),
            'warehouses' => Warehouse::query()->count(),
            'low_stock' => $stockRows->where('stock_status', 'low')->count(),
            'out_of_stock' => $stockRows->where('stock_status', 'out')->count(),
        ];
    }

    /**
     * @param  array{search: string, status: string, source_channel: string}  $filters
     * @return Collection<int, StockLedger>
     */
    private function stockLedgerRows(array $filters): Collection
    {
        return StockLedger::query()
            ->with(['order', 'user', 'warehouse'])
            ->when($filters['source_channel'] !== '', fn (Builder $query): Builder => $query->where('source_channel', $filters['source_channel']))
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $search = $filters['search'];

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('product_name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('reference_id', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->limit(50)
            ->get();
    }

    /**
     * @return Collection<int, string>
     */
    private function stockLedgerSources(): Collection
    {
        return StockLedger::query()
            ->select('source_channel')
            ->distinct()
            ->orderBy('source_channel')
            ->pluck('source_channel')
            ->filter()
            ->values();
    }

    /**
     * @return Collection<int, Warehouse>
     */
    private function warehouseRows(): Collection
    {
        return Warehouse::query()
            ->with(['stocks.variant.product'])
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, StockAudit>
     */
    private function stockAuditRows(): Collection
    {
        return StockAudit::query()
            ->with(['warehouse', 'creator', 'completedBy'])
            ->latest()
            ->limit(20)
            ->get();
    }

    private function activeStockAudit(Request $request): ?StockAudit
    {
        $auditId = (int) $request->integer('audit_id');

        if ($auditId <= 0) {
            return StockAudit::query()->with(['warehouse', 'creator', 'completedBy'])->latest()->first();
        }

        return StockAudit::query()->with(['warehouse', 'creator', 'completedBy'])->find($auditId);
    }

    /**
     * @return Collection<int, StockAuditItem>
     */
    private function activeStockAuditItems(Request $request): Collection
    {
        $audit = $this->activeStockAudit($request);

        if (! $audit instanceof StockAudit) {
            return collect();
        }

        return $audit->items()
            ->orderBy('product_name')
            ->orderBy('variant_name')
            ->get();
    }
}
