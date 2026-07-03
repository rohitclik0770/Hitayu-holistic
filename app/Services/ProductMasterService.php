<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Warehouse;
use App\Services\EcommerceChannelService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ProductMasterService
{
    public function __construct(private readonly EcommerceChannelService $channelService) {}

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
                        ->orWhere('shopify_product_id', 'like', "%{$search}%")
                        ->orWhereHas('variants', function (Builder $query) use ($search): void {
                            $query
                                ->where('sku', 'like', "%{$search}%")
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
            'filters' => [
                'search' => (string) $request->string('search'),
                'status' => (string) $request->string('status'),
            ],
            'channelOptions' => $this->channelService->activeOptions(),
            'warehouseRows' => Warehouse::query()->with('channel')->orderBy('name')->get(),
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
            'unavailable_products' => Product::where('status', 'unavailable')->count(),
            'total_variants' => Product::query()->withCount('variants')->get()->sum('variants_count'),
        ];
    }
}
