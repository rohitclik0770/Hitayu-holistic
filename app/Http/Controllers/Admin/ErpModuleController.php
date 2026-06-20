<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AssignedOrderDashboardService;
use App\Services\ErpModuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ErpModuleController extends Controller
{
    public function dashboard(ErpModuleService $erpModuleService): View
    {
        return view('admin.dashboard.index', $erpModuleService->dashboard()->toViewData());
    }

    public function orders(string $segment, Request $request, ErpModuleService $erpModuleService, AssignedOrderDashboardService $assignedOrderDashboardService): View|JsonResponse
    {
        if ($segment === 'assigned-orders') {
            if ($request->ajax()) {
                return response()->json($assignedOrderDashboardService->gridData($request));
            }

            return view('admin.orders.assigned-dashboard', $assignedOrderDashboardService->pageData($request));
        }

        return view('admin.modules.index', $erpModuleService->orders($segment)->toViewData());
    }

    public function calling(Request $request, ErpModuleService $erpModuleService, AssignedOrderDashboardService $assignedOrderDashboardService): View|JsonResponse
    {
        return $this->orders('assigned-orders', $request, $erpModuleService, $assignedOrderDashboardService);
    }

    public function packing(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->packing()->toViewData());
    }

    public function shiprocket(string $segment, ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->shiprocket($segment)->toViewData());
    }

    public function payments(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->payments()->toViewData());
    }

    public function customers(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('customers', 'Customers', '360 degree customer profile, orders, communication and payment history.')->toViewData());
    }

    public function products(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('products', 'Products', 'Product catalog, variants, SKU and Shopify mapping.')->toViewData());
    }

    public function team(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('team', 'Team Members', 'Calling, packing, dispatch and account team management.')->toViewData());
    }

    public function permissions(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('permissions', 'Roles & Permissions', 'Dynamic role permissions and user overrides.')->toViewData());
    }

    public function reports(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('reports', 'Reports', 'Order, payment, team, Shiprocket, NDR, RTO and productivity reports.')->toViewData());
    }

    public function settings(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('settings', 'ERP Settings', 'Shopify, PayU, Shiprocket, WhatsApp, SMS, IVR and automation configuration.')->toViewData());
    }

    public function logs(ErpModuleService $erpModuleService): View
    {
        return view('admin.modules.index', $erpModuleService->simple('logs', 'Logs', 'Activity, audit, webhook, integration and notification logs.')->toViewData());
    }
}
