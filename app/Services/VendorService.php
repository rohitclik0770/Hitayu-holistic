<?php

namespace App\Services;

use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class VendorService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $vendors = Vendor::query()
            ->withCount('products')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('gst_number', 'like', "%{$search}%");
                });
            })
            ->latest('updated_at')
            ->get();

        return [
            'vendors' => $vendors,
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
            'total_vendors' => Vendor::count(),
            'active_vendors' => Vendor::where('is_active', true)->count(),
            'inactive_vendors' => Vendor::where('is_active', false)->count(),
        ];
    }
}
