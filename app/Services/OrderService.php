<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private readonly OrderWorkflowService $orderWorkflowService,
    ) {}

    public function markConverted(Order $order, ?string $remarks = null): Order
    {
        return DB::transaction(fn (): Order => $this->orderWorkflowService->transition(
            $order,
            OrderStatus::VerificationPending,
            $remarks ?? 'Order converted by calling team.',
            ['outcome' => 'converted']
        ));
    }

    public function markRejected(Order $order, string $remarks): Order
    {
        return DB::transaction(fn (): Order => $this->orderWorkflowService->transition(
            $order,
            OrderStatus::Cancelled,
            $remarks,
            ['outcome' => 'rejected']
        ));
    }
}
