<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\ShipmentException;
use App\Models\WebhookLog;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Services\DashboardService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class DashboardServiceTest extends TestCase
{
    public function test_it_returns_dashboard_data_from_repository(): void
    {
        $repository = new class implements DashboardRepositoryInterface
        {
            public function metrics(): array
            {
                return ['orders_today' => 3];
            }

            /**
             * @return Collection<int, Order>
             */
            public function recentOrders(int $limit): Collection
            {
                return collect([new Order(['test_limit' => $limit])]);
            }

            /**
             * @return Collection<int, WebhookLog>
             */
            public function failedWebhooks(int $limit): Collection
            {
                return collect([new WebhookLog(['test_limit' => $limit])]);
            }

            /**
             * @return Collection<int, ShipmentException>
             */
            public function openShipmentExceptions(int $limit): Collection
            {
                return collect([new ShipmentException(['test_limit' => $limit])]);
            }
        };

        $data = (new DashboardService($repository))->data();

        $this->assertSame(['orders_today' => 3], $data->metrics);
        $this->assertSame(10, $data->recentOrders->first()?->getAttribute('test_limit'));
        $this->assertSame(5, $data->failedWebhooks->first()?->getAttribute('test_limit'));
        $this->assertSame(5, $data->exceptions->first()?->getAttribute('test_limit'));
    }
}
