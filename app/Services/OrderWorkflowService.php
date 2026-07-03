<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderStatusChanged;
use App\Models\Order;

class OrderWorkflowService
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function transition(Order $order, OrderStatus $toStatus, ?string $note = null, array $meta = []): Order
    {
        $fromStatus = null;
        if ($order->status instanceof OrderStatus) {
            $fromStatus = $order->status->value;
        } elseif (is_string($order->status)) {
            $fromStatus = $order->status;
        }

        if ($fromStatus === $toStatus->value) {
            return $order;
        }

        $order->forceFill(['status' => $toStatus])->save();

        $order->statusHistories()->create([
            'from_status' => $fromStatus,
            'to_status' => $toStatus->value,
            'note' => $note,
            'meta' => $meta,
            'created_by' => $this->currentUserId(),
        ]);

        OrderStatusChanged::dispatch($order, $fromStatus, $toStatus->value, $note, $meta, $this->currentUserId());
        app(InventoryStockService::class)->syncOrder($order->refresh()->load('items'), null, $note, $meta);

        return $order->refresh();
    }

    private function currentUserId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
