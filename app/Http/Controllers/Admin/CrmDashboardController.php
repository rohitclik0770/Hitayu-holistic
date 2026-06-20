<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use Illuminate\View\View;

class CrmDashboardController extends Controller
{
    public function __invoke(DashboardService $dashboardService): View
    {
        return view('crm.dashboard', $dashboardService->data()->toViewData());
    }
}
