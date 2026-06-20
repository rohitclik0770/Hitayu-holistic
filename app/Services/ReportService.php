<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Collection;

class ReportService
{
    /**
     * @return Collection<int, Order>
     */
    public function recentOrdersForExport(int $limit = 100): Collection
    {
        return Order::query()
            ->with(['customer', 'shipment'])
            ->latest()
            ->limit($limit)
            ->get()
            ->toBase();
    }
}
