<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Customer360Service;
use App\Services\CustomerReadService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request, CustomerReadService $customerReadService): View
    {
        return view('admin.customers.index', $customerReadService->data($request));
    }

    public function show(Customer $customer, Customer360Service $customer360Service): View
    {
        return view('admin.customers.show', $customer360Service->data($customer));
    }
}
