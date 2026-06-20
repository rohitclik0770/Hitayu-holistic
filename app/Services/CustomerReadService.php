<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class CustomerReadService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $customers = Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id'), 'orders' => fn ($query) => $query->latest('ordered_at')])
            ->withCount('orders')
            ->when($request->filled('search'), function (Builder $query) use ($request): void {
                $search = (string) $request->string('search');

                $query->where(function (Builder $query) use ($search): void {
                    $query
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('shopify_customer_id', 'like', "%{$search}%")
                        ->orWhereHas('orders', fn (Builder $query): Builder => $query->where('order_number', 'like', "%{$search}%"));
                });
            })
            ->latest('updated_at')
            ->get();

        return [
            'customers' => $customers,
            'stats' => $this->stats(),
            'filters' => [
                'search' => (string) $request->string('search'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function stats(): array
    {
        return [
            'total_customers' => Customer::count(),
            'shopify_customers' => Customer::whereNotNull('shopify_customer_id')->count(),
            'with_orders' => Customer::has('orders')->count(),
            'with_phone' => Customer::whereNotNull('phone')->where('phone', '<>', '')->count(),
        ];
    }
}
