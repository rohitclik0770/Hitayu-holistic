<?php

namespace App\Repositories\Contracts;

use App\Models\Order;
use App\Models\ShipmentException;
use App\Models\WebhookLog;
use Illuminate\Support\Collection;

interface DashboardRepositoryInterface
{
    /**
     * @return array<string, int|float|string>
     */
    public function metrics(): array;

    /**
     * @return Collection<int, Order>
     */
    public function recentOrders(int $limit): Collection;

    /**
     * @return Collection<int, WebhookLog>
     */
    public function failedWebhooks(int $limit): Collection;

    /**
     * @return Collection<int, ShipmentException>
     */
    public function openShipmentExceptions(int $limit): Collection;
}
