<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\View\View;

class CrmDashboardController extends Controller
{
    public function __invoke(DashboardService $dashboardService): View
    {
        abort_unless(user_can('dashboard.view'), 403);

        return view('crm.dashboard', $dashboardService->data()->toViewData());
    }
}
