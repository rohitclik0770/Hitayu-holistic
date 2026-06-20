<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ProductMasterService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductMasterController extends Controller
{
    public function __invoke(Request $request, ProductMasterService $productMasterService): View
    {
        return view('admin.products.index', $productMasterService->data($request));
    }
}
