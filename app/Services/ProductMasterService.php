<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ProductMasterService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $products = Product::query()
            ->with(['variants' => fn ($query) => $query->orderBy('id')])
            ->withCount('variants')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhere('hsn_code', 'like', "%{$search}%")
                        ->orWhere('shopify_product_id', 'like', "%{$search}%")
                        ->orWhereHas('variants', function (Builder $query) use ($search): void {
                            $query
                                ->where('sku', 'like', "%{$search}%")
                                ->orWhere('hsn_code', 'like', "%{$search}%")
                                ->orWhere('shopify_variant_id', 'like', "%{$search}%")
                                ->orWhere('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')))
            ->latest('updated_at')->get();

        return [
            'products' => $products,
            'stats' => $this->stats(),
            'defaults' => $this->defaults(),
            'filters' => [
                'search' => (string) $request->string('search'),
                'status' => (string) $request->string('status'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(): array
    {
        return [
            'total_products' => Product::count(),
            'active_products' => Product::where('status', 'active')->count(),
            'draft_products' => Product::where('status', 'draft')->count(),
            'total_variants' => Product::query()->withCount('variants')->get()->sum('variants_count'),
        ];
    }

    /**
     * @return array{gst_rate: float, tax_included: bool}
     */
    private function defaults(): array
    {
        $settings = app(IntegrationSettingsService::class);

        return [
            'gst_rate' => (float) $settings->value('product_catalog', 'default_gst_rate', '5'),
            'tax_included' => $settings->value('product_catalog', 'default_tax_included', 'excluded') === 'included',
        ];
    }
}
