<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockLedger;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WebhookLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class InventoryStockService
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function syncOrder(Order $order, ?string $sourceChannel = null, ?string $note = null, array $meta = []): void
    {
        $order->loadMissing(['items.product', 'items.productVariant.product', 'channel']);
        $sourceChannel ??= $this->sourceChannelForOrder($order, $meta);
        $desiredQuantities = $this->shouldHoldStock($order) ? $this->orderQuantities($order) : collect();

        $currentReserved = DB::table('stock_reservations')
            ->where('order_id', $order->id)
            ->pluck('quantity', 'product_variant_id')
            ->map(fn (mixed $quantity): int => (int) $quantity);

        $variantIds = $desiredQuantities->keys()->merge($currentReserved->keys())->unique()->values();

        foreach ($variantIds as $variantId) {
            $variant = ProductVariant::query()->with(['product', 'channel'])->find((int) $variantId);

            if (! $variant instanceof ProductVariant) {
                continue;
            }

            $current = (int) ($currentReserved[$variant->id] ?? 0);
            $desired = (int) ($desiredQuantities[$variant->id] ?? 0);
            $delta = $desired - $current;

            if ($delta !== 0) {
                $this->adjustVariant(
                    $variant,
                    -$delta,
                    $sourceChannel,
                    $order,
                    $note ?: $this->orderNote($delta, $sourceChannel, $order),
                    $meta + ['reservation_previous' => $current, 'reservation_updated' => $desired],
                    $this->actorType($meta)
                );
            }

            $this->storeReservation($order, $variant->id, $desired);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function setVariantStockFromWebhook(ProductVariant $variant, int $updatedStock, ?WebhookLog $webhookLog, array $payload, ?Warehouse $warehouse = null): void
    {
        if ($warehouse instanceof Warehouse) {
            $this->setWarehouseStock(
                $variant,
                $warehouse,
                $updatedStock,
                'Inventory Webhook',
                'Stock updated to '.$updatedStock.' from Inventory Webhook at '.$warehouse->name.'.',
                [
                    'webhook_log_id' => $webhookLog?->id,
                    'payload' => $payload,
                ],
                'webhook',
                $webhookLog?->event_id
            );

            return;
        }

        $this->setVariantStock(
            $variant,
            $updatedStock,
            'Inventory Webhook',
            null,
            'Stock updated to '.$updatedStock.' from Inventory Webhook.',
            [
                'webhook_log_id' => $webhookLog?->id,
                'payload' => $payload,
            ],
            'webhook',
            $webhookLog?->event_id
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function setWarehouseStock(ProductVariant $variant, Warehouse $warehouse, int $updatedStock, string $sourceChannel, ?string $note = null, array $meta = [], string $actorType = 'system', ?string $referenceId = null): ?StockLedger
    {
        return DB::transaction(function () use ($variant, $warehouse, $updatedStock, $sourceChannel, $note, $meta, $actorType, $referenceId): ?StockLedger {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);
            $warehouseStock = WarehouseStock::query()->firstOrNew([
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
            ]);
            $previousStock = (int) ($warehouseStock->exists ? $warehouseStock->quantity : 0);
            $quantityDelta = $updatedStock - $previousStock;

            $warehouseStock->forceFill([
                'quantity' => $updatedStock,
                'synced_at' => now(),
                'raw_payload' => $meta['payload'] ?? null,
            ])->save();

            $this->writeStock($variant, $this->warehouseTotal($variant));

            if ($quantityDelta === 0) {
                return null;
            }

            return $this->ledger($variant, $previousStock, $updatedStock, $quantityDelta, $sourceChannel, null, $note, $meta, $actorType, $referenceId, $warehouse);
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function adjustVariant(ProductVariant $variant, int $quantityDelta, string $sourceChannel, ?Order $order = null, ?string $note = null, array $meta = [], string $actorType = 'system', ?string $referenceId = null): ?StockLedger
    {
        if ($quantityDelta === 0) {
            return null;
        }

        return DB::transaction(function () use ($variant, $quantityDelta, $sourceChannel, $order, $note, $meta, $actorType, $referenceId): StockLedger {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);
            $previousStock = $this->stock($variant);
            $updatedStock = $previousStock + $quantityDelta;

            $this->writeStock($variant, $updatedStock);

            return $this->ledger($variant, $previousStock, $updatedStock, $quantityDelta, $sourceChannel, $order, $note, $meta, $actorType, $referenceId);
        });
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function setVariantStock(ProductVariant $variant, int $updatedStock, string $sourceChannel, ?Order $order = null, ?string $note = null, array $meta = [], string $actorType = 'system', ?string $referenceId = null): ?StockLedger
    {
        return DB::transaction(function () use ($variant, $updatedStock, $sourceChannel, $order, $note, $meta, $actorType, $referenceId): ?StockLedger {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);
            $previousStock = $this->stock($variant);
            $quantityDelta = $updatedStock - $previousStock;

            if ($quantityDelta === 0) {
                return null;
            }

            $this->writeStock($variant, $updatedStock);

            return $this->ledger($variant, $previousStock, $updatedStock, $quantityDelta, $sourceChannel, $order, $note, $meta, $actorType, $referenceId);
        });
    }

    private function shouldHoldStock(Order $order): bool
    {
        $status = $order->status instanceof OrderStatus ? $order->status->value : (string) $order->status;

        return ! in_array($status, [
            OrderStatus::Cancelled->value,
            OrderStatus::Refunded->value,
            OrderStatus::RtoReceived->value,
        ], true);
    }

    /**
     * @return Collection<int, int>
     */
    private function orderQuantities(Order $order): Collection
    {
        return $order->items
            ->filter(fn ($item): bool => $item->product_variant_id !== null && (int) $item->quantity > 0)
            ->groupBy('product_variant_id')
            ->map(fn (Collection $items): int => (int) $items->sum('quantity'));
    }

    private function storeReservation(Order $order, int $variantId, int $quantity): void
    {
        if ($quantity <= 0) {
            DB::table('stock_reservations')
                ->where('order_id', $order->id)
                ->where('product_variant_id', $variantId)
                ->update([
                    'quantity' => 0,
                    'status' => 'released',
                    'released_at' => now(),
                    'updated_at' => now(),
                ]);

            return;
        }

        DB::table('stock_reservations')->updateOrInsert(
            ['order_id' => $order->id, 'product_variant_id' => $variantId],
            [
                'quantity' => $quantity,
                'status' => 'reserved',
                'released_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    private function stock(ProductVariant $variant): int
    {
        return (int) data_get($variant->meta, 'quantity_available', 0);
    }

    private function writeStock(ProductVariant $variant, int $stock): void
    {
        $meta = is_array($variant->meta) ? $variant->meta : [];
        $meta['quantity_available'] = $stock;
        $variant->forceFill(['meta' => $meta])->save();
    }

    private function warehouseTotal(ProductVariant $variant): int
    {
        return (int) WarehouseStock::query()
            ->where('product_variant_id', $variant->id)
            ->sum('quantity');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function ledger(ProductVariant $variant, int $previousStock, int $updatedStock, int $quantityDelta, string $sourceChannel, ?Order $order, ?string $note, array $meta, string $actorType, ?string $referenceId, ?Warehouse $warehouse = null): StockLedger
    {
        $attributes = [
            'product_id' => $variant->product_id,
            'product_variant_id' => $variant->id,
            'channel_id' => $variant->channel_id ?: $variant->product?->channel_id,
            'warehouse_id' => $warehouse?->id,
            'order_id' => $order?->id,
            'product_name' => $variant->product?->name ?: $variant->name ?: 'Product',
            'sku' => $variant->sku ?: $variant->product?->sku,
            'previous_stock' => $previousStock,
            'updated_stock' => $updatedStock,
            'quantity_changed' => abs($quantityDelta),
            'movement_type' => $quantityDelta < 0 ? 'debit' : 'credit',
            'source_channel' => $sourceChannel,
            'reference_id' => $referenceId ?: $order?->order_number ?: $order?->source_reference,
            'actor_type' => $actorType,
            'created_by' => $actorType === 'user' ? $this->currentUserId() : null,
            'note' => $note,
            'meta' => $meta,
        ];

        if (Schema::hasColumn('stock_ledgers', 'quantity_delta')) {
            $attributes['quantity_delta'] = $quantityDelta;
        }

        if (Schema::hasColumn('stock_ledgers', 'balance_after')) {
            $attributes['balance_after'] = $updatedStock;
        }

        return StockLedger::create($attributes);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function sourceChannelForOrder(Order $order, array $meta = []): string
    {
        $action = (string) Arr::get($meta, 'action');

        if (str_contains($action, 'cancel') || in_array($order->status instanceof OrderStatus ? $order->status->value : (string) $order->status, [OrderStatus::Cancelled->value, OrderStatus::Refunded->value, OrderStatus::RtoReceived->value], true)) {
            return 'Return / Cancellation';
        }

        return match ((string) $order->source) {
            'ivr' => 'IVR Order',
            'shopify_abandoned_checkout' => 'Abandoned Order',
            'manual', 'crm_manual' => 'Manual CRM Order',
            'shopify' => 'Shopify Order',
            default => $order->shopify_order_id ? 'Shopify Order' : 'Manual CRM Order',
        };
    }

    private function orderNote(int $reservationDelta, string $sourceChannel, Order $order): string
    {
        $quantity = abs($reservationDelta);

        if ($reservationDelta > 0) {
            return "Stock reduced by {$quantity} due to {$sourceChannel} #{$order->order_number}.";
        }

        return "Stock restored by {$quantity} due to {$sourceChannel} #{$order->order_number}.";
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function actorType(array $meta): string
    {
        if (Arr::get($meta, 'webhook_log_id')) {
            return 'webhook';
        }

        return $this->currentUserId() ? 'user' : 'system';
    }

    private function currentUserId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
