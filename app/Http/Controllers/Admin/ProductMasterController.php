<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Services\ProductMasterService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ProductMasterController extends Controller
{
    public function __invoke(Request $request, ProductMasterService $productMasterService): View
    {
        return view('admin.products.index', $productMasterService->data($request));
    }

    public function syncShopify(ShopifyAdminTokenService $tokenService): RedirectResponse
    {
        try {
            $tokenService->accessToken();
        } catch (Throwable $exception) {
            return back()->with('error', 'Shopify product sync was not queued: '.$exception->getMessage());
        }

        SyncShopifyProductsPageJob::dispatch()->onQueue('shopify-sync');

        return back()->with('success', 'Shopify product sync queued successfully.');
    }
}
