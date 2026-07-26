<?php

namespace App\Services;

use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WarehouseService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $warehouses = Warehouse::query()
            ->withCount('stocks')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('pickup_location', 'like', "%{$search}%")
                        ->orWhere('pincode', 'like', "%{$search}%");
                });
            })
            ->latest('updated_at')
            ->get();

        return [
            'warehouses' => $warehouses,
            'stats' => $this->stats(),
            'filters' => [
                'search' => (string) $request->string('search'),
            ],
        ];
    }

    /**
     * @return array<string, int>
     */
    private function stats(): array
    {
        return [
            'total_warehouses' => Warehouse::count(),
            'active_warehouses' => Warehouse::where('is_active', true)->count(),
            'inactive_warehouses' => Warehouse::where('is_active', false)->count(),
        ];
    }
}
