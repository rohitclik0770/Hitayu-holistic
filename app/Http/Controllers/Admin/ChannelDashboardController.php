<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\EcommerceChannelService;
use App\Services\IvrDashboardService;
use App\Services\ShopifyDashboardService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChannelDashboardController extends Controller
{
    public function ivr(IvrDashboardService $service): View
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        return view('admin.ivr.dashboard', $service->data());
    }

    public function shopify(Request $request, ShopifyDashboardService $service, EcommerceChannelService $channelService): View
    {
        abort_unless(user_can('orders.view'), 403);

        return view('admin.shopify.dashboard', $service->data($channelService->selectedId($request)));
    }
}
