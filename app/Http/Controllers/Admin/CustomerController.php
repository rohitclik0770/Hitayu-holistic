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
        return view('admin.customers.index', $customerReadService->data($request));
    }
}
