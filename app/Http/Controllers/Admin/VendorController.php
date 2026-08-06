<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyVendorRequest;
use App\Http\Requests\StoreVendorRequest;
use App\Models\Product;
use App\Models\Vendor;
use App\Services\IntegrationSettingsService;
use App\Services\VendorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VendorController extends Controller
{
    public function __invoke(Request $request, VendorService $vendorService): View
    {
        abort_unless(user_can('masters.vendor'), 403);

        return view('admin.vendors.index', $vendorService->data($request));
    }

    public function store(StoreVendorRequest $request): RedirectResponse
    {
        Vendor::create($this->vendorValues($request->validated()));

        return back()->with('success', 'Vendor added successfully.');
    }

    public function update(StoreVendorRequest $request, Vendor $vendor): RedirectResponse
    {
        $vendor->update($this->vendorValues($request->validated()));

        return back()->with('success', 'Vendor updated successfully.');
    }

    public function destroy(DestroyVendorRequest $request, Vendor $vendor): RedirectResponse
    {
        $vendor->delete();

        return back()->with('success', 'Vendor removed successfully.');
    }

    public function products(Vendor $vendor): View
    {
        abort_unless(user_can('masters.vendor'), 403);

        $allocatedProductIds = $vendor->products()->pluck('products.id')->all();

        return view('admin.vendors.products', [
            'vendor' => $vendor,
            'products' => Product::query()->where('status', 'active')->orderBy('name')->get(),
            'allocatedProductIds' => $allocatedProductIds,
        ]);
    }

    public function syncProducts(Request $request, Vendor $vendor): RedirectResponse
    {
        abort_unless(user_can('masters.vendor.edit'), 403);

        $productIds = collect($request->input('product_id', []))
            ->filter(fn ($id): bool => Product::whereKey($id)->exists())
            ->values()
            ->all();

        $vendor->products()->sync($productIds);

        return back()->with('success', 'Vendor product allocation updated.');
    }

    public function poProducts(Vendor $vendor): JsonResponse
    {
        abort_unless(user_can('inventory.po.generate'), 403);

        $defaultGstRate = (float) app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');

        $products = $vendor->products()
            ->with(['variants' => fn ($query) => $query->orderBy('id')])
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'variants' => $product->variants->map(fn ($variant): array => [
                    'id' => $variant->id,
                    'name' => $variant->name ?: 'Default variant',
                    'sku' => $variant->sku,
                    'price' => $variant->price,
                    'gst_rate' => (float) ($variant->gst_rate ?? $product->gst_rate ?? $defaultGstRate),
                ])->values()->all(),
            ]);

        return response()->json(['products' => $products]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function vendorValues(array $data): array
    {
        return [
            'name' => $data['name'],
            'company_name' => $data['company_name'] ?? null,
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'gst_number' => $data['gst_number'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'pincode' => $data['pincode'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
