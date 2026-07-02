<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class CustomerReadService
{
    public function __construct(private readonly StaffDataScopeService $staffDataScope) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $customers = Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id'), 'orders' => fn ($query) => $query->latest('ordered_at')])
            ->withCount('orders')
            ->when(! $this->staffDataScope->canViewAll($request->user()), fn (Builder $query): Builder => $this->applyCustomerScope($query))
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
        $customers = fn (): Builder => Customer::query()
            ->when(! $this->staffDataScope->canViewAll(), fn (Builder $query): Builder => $this->applyCustomerScope($query));

        return [
            'total_customers' => $customers()->count(),
            'shopify_customers' => $customers()->whereNotNull('shopify_customer_id')->count(),
            'with_orders' => $customers()->has('orders')->count(),
            'with_phone' => $customers()->whereNotNull('phone')->where('phone', '<>', '')->count(),
        ];
    }

    private function applyCustomerScope(Builder $query): Builder
    {
        $visibleUserIds = $this->staffDataScope->visibleUserIds();

        return $query->where(function (Builder $query) use ($visibleUserIds): void {
            if (Schema::hasColumn('customers', 'created_by')) {
                $query->whereIn('customers.created_by', $visibleUserIds);
            }

            $query->orWhereHas('orders', fn (Builder $order): Builder => $order->whereIn('orders.assigned_to', $visibleUserIds))
                ->orWhereHas('orders.ivrCalls', fn (Builder $call): Builder => $call->whereIn('ivr_calls.assigned_to', $visibleUserIds));
        });
    }
}
