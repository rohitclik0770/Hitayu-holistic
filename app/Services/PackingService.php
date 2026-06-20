<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PackingItem;
use Illuminate\Support\Facades\DB;

class PackingService
{
    public function __construct(
        private readonly OrderWorkflowService $orderWorkflowService,
    ) {}

    public function startPacking(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            $order->loadMissing('items');

            foreach ($order->items as $item) {
                PackingItem::firstOrCreate(
                    ['order_id' => $order->id, 'order_item_id' => $item->id],
                    [
                        'sku' => $item->sku,
                        'item_name' => $item->name,
                        'quantity_expected' => $item->quantity,
                    ]
                );
            }

            return $this->orderWorkflowService->transition($order, OrderStatus::Picking, 'Packing started.');
        });
    }
}
