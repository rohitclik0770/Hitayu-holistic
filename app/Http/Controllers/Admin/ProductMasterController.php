<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\IntegrationSettingsService;
use App\Services\ProductMasterService;
use App\Services\ShiprocketProductCommercialBackfillService;
use App\Services\ShopifyAdminProductSyncService;
use App\Services\ShopifyAdminTokenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

class ProductMasterController extends Controller
{
    public function __invoke(Request $request, ProductMasterService $productMasterService): View
    {
        abort_unless(user_can(['orders.view', 'settings.integrations']), 403);

        return view('admin.products.index', $productMasterService->data($request));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(user_can('settings.integrations'), 403);

        $data = $this->validatedProductData($request);

        DB::transaction(function () use ($data): void {
            $product = Product::create($this->productValues($data));
            $this->syncVariants($product, $data['variants'] ?? []);
        });

        return back()->with('success', 'Product added successfully.');
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless(user_can('settings.integrations'), 403);

        $data = $this->validatedProductData($request);

        DB::transaction(function () use ($product, $data): void {
            $product->update($this->productValues($data));
            $this->syncVariants($product, $data['variants'] ?? []);
        });

        return back()->with('success', 'Product updated successfully.');
    }

    public function syncShopify(
        ShopifyAdminTokenService $tokenService,
        ShopifyAdminProductSyncService $syncService,
        ShiprocketProductCommercialBackfillService $shiprocketBackfillService
    ): RedirectResponse {
        abort_unless(user_can('settings.integrations'), 403);

        try {
            $tokenService->accessToken();
        } catch (Throwable $exception) {
            return back()->with('error', 'Shopify product sync was not queued: '.$exception->getMessage());
        }

        try {
            $result = $syncService->syncAll();
            $backfill = $shiprocketBackfillService->backfillFromRecentOrders();
        } catch (Throwable $exception) {
            return back()->with('error', 'Shopify product sync failed: '.$exception->getMessage());
        }

        return back()->with(
            'success',
            "Shopify catalog synced. Imported {$result['imported']} product(s) across {$result['pages']} page(s). Shiprocket SKU backfill updated {$backfill['updated']} item(s)."
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedProductData(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:120'],
            'hsn_code' => ['nullable', 'string', 'max:40'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'product_type' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'in:active,draft,deleted'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'description' => ['nullable', 'string'],
            'variants' => ['nullable', 'array'],
            'variants.*.id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'variants.*.name' => ['nullable', 'string', 'max:255'],
            'variants.*.sku' => ['nullable', 'string', 'max:120'],
            'variants.*.hsn_code' => ['nullable', 'string', 'max:40'],
            'variants.*.price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'variants.*.tax_included' => ['nullable', 'boolean'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0'],
            'variants.*.remove' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function productValues(array $data): array
    {
        return [
            'name' => $data['name'],
            'sku' => $this->nullableString($data['sku'] ?? null),
            'hsn_code' => $this->nullableString($data['hsn_code'] ?? null),
            'vendor' => $this->nullableString($data['vendor'] ?? null),
            'product_type' => $this->nullableString($data['product_type'] ?? null),
            'status' => $data['status'],
            'image_url' => $this->nullableString($data['image_url'] ?? null),
            'description' => $this->nullableString($data['description'] ?? null),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function syncVariants(Product $product, array $variants): void
    {
        $defaultGstRate = $this->defaultGstRate();
        $defaultTaxIncluded = $this->defaultTaxIncluded();

        foreach ($variants as $variantData) {
            if ((bool) Arr::get($variantData, 'remove', false) && filled(Arr::get($variantData, 'id'))) {
                ProductVariant::query()
                    ->where('product_id', $product->id)
                    ->where('id', (int) Arr::get($variantData, 'id'))
                    ->delete();

                continue;
            }

            $hasVariantData = collect([
                Arr::get($variantData, 'name'),
                Arr::get($variantData, 'sku'),
                Arr::get($variantData, 'hsn_code'),
                Arr::get($variantData, 'price'),
            ])->contains(fn ($value): bool => filled($value));

            if (! $hasVariantData) {
                continue;
            }

            $variant = filled(Arr::get($variantData, 'id'))
                ? ProductVariant::query()->where('product_id', $product->id)->find((int) Arr::get($variantData, 'id'))
                : new ProductVariant(['product_id' => $product->id]);

            if (! $variant instanceof ProductVariant) {
                continue;
            }

            $variant->forceFill([
                'product_id' => $product->id,
                'name' => $this->nullableString(Arr::get($variantData, 'name')) ?: 'Default variant',
                'sku' => $this->nullableString(Arr::get($variantData, 'sku')),
                'hsn_code' => $this->nullableString(Arr::get($variantData, 'hsn_code')) ?: $product->hsn_code,
                'price' => $this->nullableFloat(Arr::get($variantData, 'price')) ?? 0,
                'gst_rate' => $this->nullableFloat(Arr::get($variantData, 'gst_rate')) ?? $defaultGstRate,
                'tax_included' => Arr::has($variantData, 'tax_included') ? (bool) Arr::get($variantData, 'tax_included') : $defaultTaxIncluded,
                'weight' => $this->nullableFloat(Arr::get($variantData, 'weight')),
            ])->save();
        }
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function nullableFloat(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private function defaultGstRate(): ?float
    {
        $value = app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '5');

        return is_numeric($value) ? (float) $value : null;
    }

    private function defaultTaxIncluded(): bool
    {
        return app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';
    }
}
