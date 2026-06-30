<?php

namespace App\Services;

use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class IvrCallDeskService
{
    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $agents = $this->agents();

        return [
            'calls' => $this->calls($request),
            'agents' => $agents,
            'users' => $this->ivrStaffUsers(),
            'metrics' => $this->metrics($agents),
            'productCatalog' => $this->productCatalog(),
            'filters' => [
                'status' => $request->string('status')->toString(),
                'assigned_to' => $request->string('assigned_to')->toString(),
            ],
        ];
    }

    /**
     * @return Collection<int, IvrAgentProfile>
     */
    private function agents(): Collection
    {
        return IvrAgentProfile::query()
            ->with('user.roles')
            ->withCount(['calls as open_calls_count' => fn ($query) => $query->whereNull('handled_at')])
            ->whereHas('user.roles', fn (Builder $query) => $query->whereIn('name', ['ivr_staff', 'order_staff']))
            ->whereDoesntHave('user.roles', fn (Builder $query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->orderBy('priority')
            ->orderBy('last_assigned_at')
            ->get();
    }

    /**
     * @return array<string, int>
     */
    private function metrics(Collection $agents): array
    {
        return [
            'open_calls' => IvrCall::query()->whereNull('handled_at')->count(),
            'available_agents' => $agents->where('is_available', true)->count(),
            'handled_today' => IvrCall::query()->whereDate('handled_at', today())->count(),
            'vacant_agents' => $agents
                ->where('is_available', true)
                ->filter(fn (IvrAgentProfile $agent): bool => $agent->open_calls_count < $agent->max_open_calls)
                ->count(),
        ];
    }

    private function calls(Request $request)
    {
        return IvrCall::query()
            ->with(['customer.orders.items', 'customer.addresses', 'order.items', 'order.shippingAddress', 'assignee.ivrAgentProfile', 'fallbackFrom', 'actions.paymentLink', 'actions.user'])
            ->when($request->string('status')->toString() === 'open', fn ($query) => $query->whereNull('handled_at'))
            ->when($request->string('status')->toString() === 'handled', fn ($query) => $query->whereNotNull('handled_at'))
            ->when($request->filled('assigned_to'), fn ($query) => $query->where('assigned_to', $request->integer('assigned_to')))
            ->latest('started_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function productCatalog(): array
    {
        return Product::query()
            ->with(['variants' => fn ($query) => $query->orderBy('name')->orderBy('id')])
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'status' => $product->status,
                'variants' => $product->variants->map(fn (ProductVariant $variant): array => [
                    'id' => $variant->id,
                    'name' => $variant->name ?: 'Default variant',
                    'sku' => $variant->sku ?: $product->sku,
                    'price' => (float) $variant->price,
                    'quantity' => (int) data_get($variant->meta, 'quantity_available', 0),
                    'available' => $product->status === 'active' && (int) data_get($variant->meta, 'quantity_available', 0) > 0,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, User>
     */
    private function ivrStaffUsers(): Collection
    {
        return User::query()
            ->with('roles')
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', ['ivr_staff', 'order_staff']))
            ->whereDoesntHave('roles', fn (Builder $query) => $query->whereIn('name', ['admin', 'superadmin']))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
