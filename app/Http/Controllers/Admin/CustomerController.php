<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CustomerReadService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __invoke(Request $request, CustomerReadService $customerReadService): View
    {
        abort_unless(user_can(['customers.view', 'orders.view', 'leads.view']), 403);

        return view('admin.customers.index', $customerReadService->data($request));
    }
}
