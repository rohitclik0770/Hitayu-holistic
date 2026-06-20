<?php

namespace App\DTOs;

use App\Models\Order;
use App\Models\ShipmentException;
use App\Models\WebhookLog;
use Illuminate\Support\Collection;

final readonly class DashboardData
{
    /**
     * @param  array<string, int|float|string>  $metrics
     * @param  Collection<int, Order>  $recentOrders
     * @param  Collection<int, WebhookLog>  $failedWebhooks
     * @param  Collection<int, ShipmentException>  $exceptions
     */
    public function __construct(
        public array $metrics,
        public Collection $recentOrders,
        public Collection $failedWebhooks,
        public Collection $exceptions,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toViewData(): array
    {
        return [
            'metrics' => $this->metrics,
            'recentOrders' => $this->recentOrders,
            'failedWebhooks' => $this->failedWebhooks,
            'exceptions' => $this->exceptions,
        ];
    }
}
