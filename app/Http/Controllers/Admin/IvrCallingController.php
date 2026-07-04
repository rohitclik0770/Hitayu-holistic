<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordIvrCallActionRequest;
use App\Http\Requests\StoreIvrAgentRequest;
use App\Http\Requests\UpdateIvrAvailabilityRequest;
use App\Models\Customer;
use App\Models\IvrAgentProfile;
use App\Models\IvrCall;
use App\Models\IvrCallAction;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\IvrCallService;
use App\Services\StaffDataScopeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class IvrCallingController extends Controller
{
    public function index(Request $request, StaffDataScopeService $staffDataScope): View
    {
        abort_unless(user_can(['leads.ivr.view', 'leads.view']), 403);

        $executiveUsers = $this->ivrStaffUsers($staffDataScope);
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        $calls = IvrCall::query()
            ->with(['customer.orders.items', 'customer.addresses', 'order.items', 'order.shippingAddress', 'assignee', 'fallbackFrom', 'actions.paymentLink', 'actions.user'])
            ->when(! $staffDataScope->canViewAll(Auth::user()), fn (Builder $query) => $query->whereIn('assigned_to', $visibleUserIds))
            ->when($request->string('status')->toString() === 'open', fn ($query) => $query->whereNull('handled_at'))
            ->when($request->string('status')->toString() === 'handled', fn ($query) => $query->whereNotNull('handled_at'))
            ->when($request->string('status')->toString() === 'today_followups', fn ($query) => $query->whereHas('actions', fn (Builder $action): Builder => $action
                ->where('action', 'follow_up')
                ->whereDate('followup_at', today())
            ))
            ->when($request->filled('assigned_to') && $visibleUserIds->contains($request->integer('assigned_to')), fn ($query) => $query->where('assigned_to', $request->integer('assigned_to')))
            ->latest('started_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.ivr.index', [
            'calls' => $calls,
            'agents' => IvrAgentProfile::query()
                ->with('user')
                ->whereIn('user_id', $executiveUsers->pluck('id'))
                ->orderBy('priority')
                ->get(),
            'users' => $executiveUsers,
            'summary' => $this->queueSummary($staffDataScope, $executiveUsers->pluck('id')),
            'productCatalog' => $this->productCatalog(),
            'customerOptions' => $this->customerOptions($staffDataScope),
            'filters' => [
                'status' => $request->string('status')->toString(),
                'assigned_to' => $request->string('assigned_to')->toString(),
            ],
        ]);
    }

    /**
     * @param  Collection<int, int>  $executiveUserIds
     * @return array<string, int>
     */
    private function queueSummary(StaffDataScopeService $staffDataScope, Collection $executiveUserIds): array
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());
        $calls = IvrCall::query()
            ->when(! $staffDataScope->canViewAll(Auth::user()), fn (Builder $query): Builder => $query->whereIn('assigned_to', $visibleUserIds));

        $todayCalls = (clone $calls)->whereDate('started_at', today());

        $actionCount = function (array|string $actions) use ($visibleUserIds): int {
            return IvrCallAction::query()
                ->whereIn('action', (array) $actions)
                ->whereDate('created_at', today())
                ->whereHas('ivrCall', fn (Builder $query): Builder => $query->whereIn('assigned_to', $visibleUserIds))
                ->count();
        };

        return [
            'queue_calls' => (clone $calls)->whereNull('handled_at')->count(),
            'answered_today' => (clone $todayCalls)->whereIn('status', ['answered', 'completed', 'connected'])->count(),
            'missed_today' => (clone $todayCalls)->whereIn('status', ['missed', 'no-answer', 'busy', 'failed'])->count(),
            'handled_today' => (clone $calls)->whereDate('handled_at', today())->count(),
            'orders_placed' => $actionCount(['pay_now', 'partial_payment', 'pay_later']),
            'payment_done' => $actionCount(['pay_now', 'partial_payment']),
            'pay_later' => $actionCount('pay_later'),
            'follow_up' => IvrCallAction::query()
                ->where('action', 'follow_up')
                ->whereDate('followup_at', today())
                ->whereHas('ivrCall', fn (Builder $query): Builder => $query->whereIn('assigned_to', $visibleUserIds))
                ->count(),
            'cancelled' => $actionCount('cancel'),
            'available_executives' => IvrAgentProfile::query()
                ->whereIn('user_id', $executiveUserIds)
                ->where('is_available', true)
                ->count(),
        ];
    }

    public function storeAgent(StoreIvrAgentRequest $request): RedirectResponse
    {
        abort_unless(user_can('users.permissions'), 403);

        $data = $request->validated();

        IvrAgentProfile::updateOrCreate(
            ['user_id' => $data['user_id']],
            [
                'executive_number' => $data['executive_number'] ?? null,
                'priority' => $data['priority'],
                'max_open_calls' => $data['max_open_calls'],
                'is_available' => (bool) ($data['is_available'] ?? false),
            ],
        );

        return back()->with('success', 'IVR executive updated successfully.');
    }

    public function toggleAvailability(UpdateIvrAvailabilityRequest $request, IvrCallService $ivrCallService): RedirectResponse
    {
        $data = $request->validated();

        $ivrCallService->setAgentAvailability(Auth::user(), (bool) $data['is_available'], $data['executive_number'] ?? null);

        return back()->with('success', 'Your IVR availability has been updated.');
    }

    public function recordAction(RecordIvrCallActionRequest $request, IvrCall $ivrCall, IvrCallService $ivrCallService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        abort_unless($staffDataScope->canViewAll(Auth::user()) || $staffDataScope->visibleUserIds(Auth::user())->contains((int) $ivrCall->assigned_to), 403);

        $data = $request->validated();
        $permission = match ($data['action']) {
            'pay_now', 'partial_payment', 'pay_later' => 'orders.verify',
            'follow_up' => 'leads.followups.manage',
            'cancel' => 'leads.cancel',
            default => 'leads.edit',
        };
        abort_unless(user_can($permission), 403);

        $action = $ivrCallService->recordAction($ivrCall, Auth::user(), $data);
        $message = match ($action->action) {
            'pay_now' => 'PayU payment link generated for full payment.',
            'partial_payment' => 'PayU partial payment link generated.',
            'pay_later' => 'Order marked as pay later.',
            'follow_up' => 'Follow-up saved successfully.',
            'cancel' => 'Cancellation remarks saved successfully.',
            default => 'Call action saved successfully.',
        };

        return back()->with('success', $message);
    }

    private function productCatalog(): array
    {
        return Product::query()
            ->with(['variants' => fn ($query) => $query->orderBy('name')->orderBy('id')])
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product): array {
                $variants = $product->variants
                    ->filter(fn (ProductVariant $variant): bool => $this->variantAvailableForSale($variant))
                    ->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'name' => $variant->name ?: 'Default variant',
                        'sku' => $variant->sku ?: $product->sku,
                        'price' => (float) $variant->price,
                        'quantity' => (int) data_get($variant->meta, 'quantity_available', 0),
                        'available' => true,
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'status' => $product->status,
                    'variants' => $variants,
                ];
            })
            ->filter(fn (array $product): bool => $product['variants'] !== [])
            ->values()
            ->all();
    }

    private function variantAvailableForSale(ProductVariant $variant): bool
    {
        return (int) data_get($variant->meta, 'quantity_available', 0) > 0
            && ! in_array(data_get($variant->meta, 'available_for_sale', true), [false, 0, '0', 'false'], true);
    }

    private function customerOptions(StaffDataScopeService $staffDataScope): array
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return Customer::query()
            ->with(['addresses' => fn ($query) => $query->latest('id')])
            ->when(! $staffDataScope->canViewAll(Auth::user()), function (Builder $query) use ($visibleUserIds): void {
                $query->where(function (Builder $query) use ($visibleUserIds): void {
                    $query
                        ->whereHas('orders', fn (Builder $order): Builder => $order->whereIn('orders.assigned_to', $visibleUserIds))
                        ->orWhereHas('orders.ivrCalls', fn (Builder $call): Builder => $call->whereIn('ivr_calls.assigned_to', $visibleUserIds));
                });
            })
            ->orderBy('name')
            ->limit(500)
            ->get(['id', 'name', 'email', 'phone'])
            ->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->addresses->first() ? [
                    'address1' => $customer->addresses->first()->address1,
                    'address2' => $customer->addresses->first()->address2,
                    'city' => $customer->addresses->first()->city,
                    'state' => $customer->addresses->first()->state,
                    'pincode' => $customer->addresses->first()->pincode,
                ] : null,
            ])
            ->values()
            ->all();
    }

    private function ivrStaffUsers(StaffDataScopeService $staffDataScope)
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return User::query()
            ->whereIn('id', $visibleUserIds)
            ->whereHas('roles', fn (Builder $roleQuery): Builder => $roleQuery->where('name', 'ivr_staff'))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }
}
