<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncShopifyProductsPageJob;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\InventoryStockService;
use App\Services\ProductMasterService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ProductMasterController extends Controller
{
    public function __invoke(Request $request, ProductMasterService $productMasterService): View
    {
        abort_unless(user_can(['orders.view', 'settings.integrations']), 403);

        return view('admin.products.index', $productMasterService->data($request));
    }

    public function store(Request $request, InventoryStockService $stockService): RedirectResponse
    {
        abort_unless(user_can(['orders.view', 'settings.integrations', 'inventory.current_stock']), 403);

        $data = $request->validate([
            'channel_id' => ['nullable', 'integer', 'exists:ecommerce_channels,id'],
            'name' => ['required', 'string', 'max:255'],
            'variant_name' => ['nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:100'],
            'product_type' => ['nullable', 'string', 'max:255'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'initial_stock' => ['nullable', 'integer', 'min:0'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        $warehouse = filled($data['warehouse_id'] ?? null) ? Warehouse::find((int) $data['warehouse_id']) : null;

        if ($warehouse instanceof Warehouse && filled($data['channel_id'] ?? null) && $warehouse->channel_id && (int) $data['channel_id'] !== (int) $warehouse->channel_id) {
            return back()->withInput()->with('error', 'Selected warehouse belongs to another channel.');
        }

        if ($warehouse instanceof Warehouse && blank($data['channel_id'] ?? null) && $warehouse->channel_id) {
            $data['channel_id'] = $warehouse->channel_id;
        }

        DB::transaction(function () use ($data, $stockService, $warehouse): void {
            $name = trim($data['name']);
            $sku = filled($data['sku'] ?? null) ? trim($data['sku']) : null;
            $channelId = $data['channel_id'] ?? null;

            $product = Product::create([
                'channel_id' => $channelId,
                'handle' => Str::slug($name).'-'.Str::lower(Str::random(6)),
                'sku' => $sku,
                'name' => $name,
                'product_type' => $data['product_type'] ?? null,
                'description' => $data['description'] ?? null,
                'tags' => ['crm_manual'],
                'status' => 'active',
            ]);

            $variant = ProductVariant::create([
                'channel_id' => $channelId,
                'product_id' => $product->id,
                'sku' => $sku,
                'name' => filled($data['variant_name'] ?? null) ? trim($data['variant_name']) : 'Default',
                'price' => $data['price'] ?? null,
                'weight' => $data['weight'] ?? null,
                'meta' => [
                    'quantity_available' => 0,
                    'created_from' => 'crm_manual',
                ],
            ]);

            $initialStock = (int) ($data['initial_stock'] ?? 0);

            if ($warehouse instanceof Warehouse) {
                $stockService->setWarehouseStock(
                    $variant,
                    $warehouse,
                    $initialStock,
                    'Manual CRM',
                    'Initial CRM stock entered during manual product creation.',
                    ['created_from' => 'crm_manual_product'],
                    'user'
                );
            } elseif ($initialStock > 0) {
                $stockService->setVariantStock(
                    $variant,
                    $initialStock,
                    'Manual CRM',
                    null,
                    'Initial CRM stock entered during manual product creation.',
                    ['created_from' => 'crm_manual_product'],
                    'user'
                );
            }
        });

        return redirect()
            ->route('products')
            ->with('success', 'Manual product was created in Product Masters.');
    }

    public function syncShopify(ShopifyAdminTokenService $tokenService, ShopifyAdminProductSyncService $syncService): RedirectResponse
    {
        abort_unless(user_can('settings.integrations'), 403);

        try {
            $tokenService->accessToken();
        } catch (Throwable $exception) {
            return back()->with('error', 'Shopify product sync was not queued: '.$exception->getMessage());
        }

        try {
            SyncShopifyProductsPageJob::dispatch()->onQueue('shopify-sync');

            return back()->with('success', 'Shopify product sync queued successfully.');
        } catch (Throwable $exception) {
            try {
                $result = $syncService->syncAll();
            } catch (Throwable $syncException) {
                return back()->with('error', 'Shopify product sync failed: '.$syncException->getMessage());
            }

            return back()->with('success', "Queue unavailable, so Shopify products were synced directly. Imported {$result['imported']} product(s) across {$result['pages']} page(s).");
        }
    }
}
