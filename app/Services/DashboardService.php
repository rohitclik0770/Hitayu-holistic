<?php

namespace App\Services;

use App\DTOs\DashboardData;
use App\Repositories\Contracts\DashboardRepositoryInterface;

class DashboardService
{
    public function __construct(
        private readonly DashboardRepositoryInterface $dashboardRepository,
    ) {}

    public function data(): DashboardData
    {
        return new DashboardData(
            metrics: $this->dashboardRepository->metrics(),
            recentOrders: $this->dashboardRepository->recentOrders(10),
            failedWebhooks: $this->dashboardRepository->failedWebhooks(5),
            exceptions: $this->dashboardRepository->openShipmentExceptions(5),
        );
    }
}
