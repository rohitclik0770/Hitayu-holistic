<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\StockLedger;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\WebhookLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class InventoryStockService
{
    /** @param  array<string, mixed>  $meta */
    public function syncOrder(Order $order, ?string $sourceChannel = null, ?string $note = null, array $meta = []): void
    {
        $order->loadMissing(['items.product', 'items.productVariant.product', 'channel']);
        $sourceChannel ??= $this->sourceChannelForOrder($order, $meta);

        $status = $order->status instanceof OrderStatus ? $order->status : OrderStatus::from((string) $order->status);
        $bucket = $this->targetBucket($status);

        $orderQuantities = $this->orderQuantities($order);

        $existingReservations = StockReservation::query()
            ->where('order_id', $order->id)
            ->get()
            ->keyBy('product_variant_id');

        $variantIds = $orderQuantities->keys()->merge($existingReservations->keys())->unique()->values();

        foreach ($variantIds as $variantId) {
            $variant = ProductVariant::query()->with(['product', 'channel'])->find((int) $variantId);

            if (! $variant instanceof ProductVariant) {
                continue;
            }

            $desiredQuantity = (int) ($orderQuantities[$variant->id] ?? 0);

            $this->applyReservation($variant, $order, $bucket, $desiredQuantity, $sourceChannel, $note, $meta, $this->actorType($meta));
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

    /** @param  array<string, mixed>  $meta */
    public function setWarehouseStock(ProductVariant $variant, Warehouse $warehouse, int $updatedStock, string $sourceChannel, ?string $note = null, array $meta = [], string $actorType = 'system', ?string $referenceId = null): ?StockLedger
    {
        return DB::transaction(function () use ($variant, $warehouse, $updatedStock, $sourceChannel, $note, $meta, $actorType, $referenceId): ?StockLedger {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);
            $warehouseStock = $this->lockedWarehouseStock($warehouse, $variant);
            $previousWarehouseStock = (int) ($warehouseStock->exists ? $warehouseStock->quantity : 0);
            $quantityDelta = $updatedStock - $previousWarehouseStock;

            $warehouseStock->forceFill([
                'quantity' => $updatedStock,
                'synced_at' => now(),
                'raw_payload' => $meta['payload'] ?? null,
            ])->save();

            if ($quantityDelta === 0) {
                return null;
            }

            $previousStock = $this->stock($variant);
            $updatedStockTotal = max(0, $previousStock + $quantityDelta);
            $this->writeStock($variant, $updatedStockTotal);

            return $this->ledger($variant, $previousStock, $updatedStockTotal, $quantityDelta, $sourceChannel, null, $note, $meta, $actorType, $referenceId, $warehouse);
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
            $updatedStock = max(0, $previousStock + $quantityDelta);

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

    /**
     * @param  array<string, mixed>  $meta
     */
    public function adjustWarehouseStock(ProductVariant $variant, Warehouse $warehouse, int $quantityDelta, string $sourceChannel, ?string $note = null, array $meta = [], string $actorType = 'user', ?string $referenceId = null): ?StockLedger
    {
        if ($quantityDelta === 0) {
            return null;
        }

        return DB::transaction(function () use ($variant, $warehouse, $quantityDelta, $sourceChannel, $note, $meta, $actorType, $referenceId): StockLedger {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);
            $warehouseStock = $this->lockedWarehouseStock($warehouse, $variant);

            $previousWarehouseStock = (int) $warehouseStock->quantity;
            $updatedWarehouseStock = $previousWarehouseStock + $quantityDelta;

            abort_if($updatedWarehouseStock < 0, 422, 'Insufficient warehouse stock for this operation.');

            $warehouseStock->forceFill(['quantity' => $updatedWarehouseStock])->save();

            $previousStock = $this->stock($variant);
            $updatedStock = max(0, $previousStock + $quantityDelta);
            $this->writeStock($variant, $updatedStock);

            return $this->ledger($variant, $previousStock, $updatedStock, $quantityDelta, $sourceChannel, null, $note, $meta, $actorType, $referenceId, $warehouse);
        });
    }

    private function targetBucket(OrderStatus $status): string
    {
        return match ($status) {
            OrderStatus::Cancelled, OrderStatus::Refunded, OrderStatus::RtoReceived => 'release',
            OrderStatus::Delivered => 'consume',
            OrderStatus::PickupScheduled, OrderStatus::PickedUp, OrderStatus::InTransit,
            OrderStatus::OutForDelivery, OrderStatus::Ndr, OrderStatus::RtoInitiated => 'out',
            default => 'reserved',
        };
    }

    /** @param  array<string, mixed>  $meta */
    private function applyReservation(ProductVariant $variant, Order $order, string $bucket, int $desiredQuantity, string $sourceChannel, ?string $note, array $meta, string $actorType): void
    {
        DB::transaction(function () use ($variant, $order, $bucket, $desiredQuantity, $sourceChannel, $note, $meta, $actorType): void {
            $variant = ProductVariant::query()->with(['product', 'channel'])->lockForUpdate()->findOrFail($variant->id);

            $reservation = StockReservation::query()
                ->where('order_id', $order->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $currentStatus = $reservation->status ?? 'none';
            $currentQuantity = $reservation ? (int) $reservation->quantity : 0;

            [$targetStatus, $targetQuantity] = $this->targetReservation($bucket, $desiredQuantity);

            if ($currentStatus === $targetStatus && $currentQuantity === $targetQuantity) {
                return;
            }

            $previousReserved = (int) $variant->reserved_stock;
            $previousOut = (int) $variant->out_stock;
            $previousTotal = (int) $variant->total_stock;

            $newReserved = $previousReserved;
            $newOut = $previousOut;
            $newTotal = $previousTotal;

            if ($currentStatus === 'reserved') {
                $newReserved = max(0, $newReserved - $currentQuantity);
            } elseif ($currentStatus === 'out') {
                $newOut = max(0, $newOut - $currentQuantity);
            }

            [$newReserved, $newOut, $newTotal] = $this->applyStockBucket(
                $variant,
                $targetStatus,
                $targetQuantity,
                $currentStatus,
                $currentQuantity,
                $previousReserved,
                $previousOut,
                $previousTotal,
                $newReserved,
                $newOut,
                $newTotal
            );

            $variant->forceFill([
                'reserved_stock' => $newReserved,
                'out_stock' => $newOut,
                'total_stock' => $newTotal,
            ])->save();

            $this->saveReservation($reservation, $order, $variant, $targetStatus, $targetQuantity);
            $this->writeReservationLedger(
                $variant,
                $order,
                $targetStatus,
                $targetQuantity,
                $currentStatus,
                $currentQuantity,
                [$previousReserved, $newReserved],
                [$previousOut, $newOut],
                [$previousTotal, $newTotal],
                $sourceChannel,
                $note,
                $meta,
                $actorType
            );
        });
    }

    /**
     * @return array{string, int}
     */
    private function targetReservation(string $bucket, int $desiredQuantity): array
    {
        $targetStatus = $desiredQuantity > 0 && in_array($bucket, ['reserved', 'out'], true)
            ? $bucket
            : ($bucket === 'consume' ? 'consumed' : 'released');

        return [$targetStatus, in_array($targetStatus, ['reserved', 'out'], true) ? $desiredQuantity : 0];
    }

    /**
     * @return array{int, int, int}
     */
    private function applyStockBucket(ProductVariant $variant, string $targetStatus, int $targetQuantity, string $currentStatus, int $currentQuantity, int $previousReserved, int $previousOut, int $previousTotal, int $newReserved, int $newOut, int $newTotal): array
    {
        if ($targetStatus === 'reserved') {
            $available = $previousTotal - $previousOut - ($previousReserved - ($currentStatus === 'reserved' ? $currentQuantity : 0));

            if ($targetQuantity > $available) {
                throw new RuntimeException("Insufficient stock for {$variant->product?->name}. Requested {$targetQuantity}, available {$available}.");
            }

            $newReserved += $targetQuantity;
        } elseif ($targetStatus === 'out') {
            $available = $previousTotal - $newReserved - $newOut;

            if ($targetQuantity > $available) {
                throw new RuntimeException("Insufficient stock for {$variant->product?->name}. Requested {$targetQuantity}, available {$available}.");
            }

            $newOut += $targetQuantity;
        } elseif ($targetStatus === 'consumed') {
            $newTotal = max(0, $newTotal - $currentQuantity);
        }

        return [$newReserved, $newOut, $newTotal];
    }

    private function saveReservation(?StockReservation $reservation, Order $order, ProductVariant $variant, string $targetStatus, int $targetQuantity): void
    {
        $reservation ??= new StockReservation([
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
        ]);

        $reservation->forceFill([
            'quantity' => $targetQuantity,
            'status' => $targetStatus,
            'released_at' => $targetQuantity > 0 ? null : now(),
        ])->save();
    }

    /**
     * @param  array{int, int}  $reserved
     * @param  array{int, int}  $out
     * @param  array{int, int}  $total
     * @param  array<string, mixed>  $meta
     */
    private function writeReservationLedger(ProductVariant $variant, Order $order, string $targetStatus, int $targetQuantity, string $currentStatus, int $currentQuantity, array $reserved, array $out, array $total, string $sourceChannel, ?string $note, array $meta, string $actorType): void
    {
        [$ledgerPrevious, $ledgerUpdated] = match (true) {
            $targetStatus === 'reserved' => $reserved,
            $targetStatus === 'out' => $out,
            $targetStatus === 'consumed' => $total,
            $currentStatus === 'reserved' => $reserved,
            $currentStatus === 'out' => $out,
            default => [0, 0],
        };

        if ($ledgerPrevious === $ledgerUpdated) {
            return;
        }

        $quantity = abs($ledgerUpdated - $ledgerPrevious);
        $this->ledger(
            $variant,
            $ledgerPrevious,
            $ledgerUpdated,
            $ledgerUpdated - $ledgerPrevious,
            $sourceChannel,
            $order,
            $note ?: $this->bucketNote($targetStatus, $quantity, $sourceChannel, $order),
            $meta + ['previous_status' => $currentStatus, 'new_status' => $targetStatus, 'previous_quantity' => $currentQuantity, 'new_quantity' => $targetQuantity],
            $actorType,
            null,
            null,
            $targetStatus === 'released' ? 'credit' : 'debit'
        );
    }

    private function bucketNote(string $targetStatus, int $quantity, string $sourceChannel, Order $order): string
    {
        return match ($targetStatus) {
            'reserved' => "Reserved {$quantity} unit(s) for {$sourceChannel} #{$order->order_number}.",
            'out' => "Moved {$quantity} unit(s) to Out Stock — {$sourceChannel} #{$order->order_number} reached Pickup/Manifest in Shiprocket.",
            'consumed' => "Consumed {$quantity} unit(s) from Total Stock — {$sourceChannel} #{$order->order_number} delivered.",
            default => "Released {$quantity} unit(s) to Available — {$sourceChannel} #{$order->order_number}.",
        };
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

    private function stock(ProductVariant $variant): int
    {
        return (int) $variant->total_stock;
    }

    private function writeStock(ProductVariant $variant, int $stock): void
    {
        $variant->forceFill(['total_stock' => max(0, $stock)])->save();
    }

    private function lockedWarehouseStock(Warehouse $warehouse, ProductVariant $variant): WarehouseStock
    {
        $warehouseStock = WarehouseStock::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_variant_id', $variant->id)
            ->lockForUpdate()
            ->first();

        if ($warehouseStock instanceof WarehouseStock) {
            return $warehouseStock;
        }

        try {
            return WarehouseStock::create([
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
                'quantity' => 0,
            ]);
        } catch (QueryException) {
            return WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->firstOrFail();
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function ledger(ProductVariant $variant, int $previousStock, int $updatedStock, int $quantityDelta, string $sourceChannel, ?Order $order, ?string $note, array $meta, string $actorType, ?string $referenceId, ?Warehouse $warehouse = null, ?string $movementType = null): StockLedger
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
            'movement_type' => $movementType ?? ($quantityDelta < 0 ? 'debit' : 'credit'),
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
