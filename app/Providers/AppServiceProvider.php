<?php

namespace App\Providers;

use App\Events\OrderStatusChanged;
use App\Listeners\CancelShiprocketOrderOnOrderCancelled;
use App\Listeners\RecordOrderStatusActivity;
use App\Models\Order;
use App\Observers\OrderObserver;
use App\Repositories\Contracts\AttendanceRepositoryInterface;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Repositories\Contracts\NotificationRepositoryInterface;
use App\Repositories\Contracts\OrderRepositoryInterface;
use App\Repositories\Contracts\ShipmentRepositoryInterface;
use App\Repositories\Eloquent\EloquentAttendanceRepository;
use App\Repositories\Eloquent\EloquentDashboardRepository;
use App\Repositories\Eloquent\EloquentNotificationRepository;
use App\Repositories\Eloquent\EloquentOrderRepository;
use App\Repositories\Eloquent\EloquentShipmentRepository;
use App\Services\HeaderViewDataService;
use App\Services\SalesTeamService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DashboardRepositoryInterface::class, EloquentDashboardRepository::class);
        $this->app->bind(OrderRepositoryInterface::class, EloquentOrderRepository::class);
        $this->app->bind(AttendanceRepositoryInterface::class, EloquentAttendanceRepository::class);
        $this->app->bind(NotificationRepositoryInterface::class, EloquentNotificationRepository::class);
        $this->app->bind(ShipmentRepositoryInterface::class, EloquentShipmentRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        Order::observe(OrderObserver::class);
        Event::listen(OrderStatusChanged::class, CancelShiprocketOrderOnOrderCancelled::class);
        Event::listen(OrderStatusChanged::class, RecordOrderStatusActivity::class);

        View::composer('layout.header', function (ViewInstance $view): void {
            $canUseAttendance = function_exists('user_can') && user_can('employee.attendance');
            $headerData = app(HeaderViewDataService::class)->data(auth()->user(), $canUseAttendance);

            $view->with(array_merge($headerData->toViewData(), [
                'permissionDesignations' => collect(),
                'salesTeamMembers' => app(SalesTeamService::class)->members(),
            ]));
        });
    }
}
