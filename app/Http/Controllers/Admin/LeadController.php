<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LeadActionRequest;
use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StatusMaster;
use App\Models\User;
use App\Services\IntegrationSettingsService;
use App\Services\LeadManagementService;
use App\Services\StaffDataScopeService;
use App\Support\PermissionRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function index(Request $request, LeadManagementService $leadManagementService, StaffDataScopeService $staffDataScope, ?string $segment = null): View
    {
        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        $query = Lead::query()
            ->with(['customer', 'order', 'ivrCall', 'assignee', 'product', 'productVariant'])
            ->when(true, fn ($query) => $staffDataScope->applyAssignedScope($query, 'leads', user: Auth::user()))
            ->when($segment && $segment !== 'all', fn ($query) => $this->applySegment($query, $segment))
            ->when($request->filled('source'), fn ($query) => $query->where('source', $request->string('source')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', $request->string('payment_status')))
            ->when($request->filled('assigned_to') && $visibleUserIds->contains($request->integer('assigned_to')), fn ($query) => $query->where('assigned_to', $request->integer('assigned_to')))
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('created_at', '>=', $request->date('date_from')))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('created_at', '<=', $request->date('date_to')))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = (string) $request->string('search');
                $query->where(function ($query) use ($search): void {
                    $query->where('lead_number', 'like', "%{$search}%")
                        ->orWhere('customer_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('source_reference', 'like', "%{$search}%")
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery->where('order_number', 'like', "%{$search}%"));
                });
            })
            ->latest();

        return view('admin.leads.index', [
            'leads' => $query->get(),
            'stats' => $leadManagementService->stats(),
            'segment' => $segment ?: 'all',
            'sources' => Lead::SOURCES,
            'statuses' => $this->leadStatuses(),
            'paymentStatuses' => Lead::PAYMENT_STATUSES,
            'users' => User::query()->whereIn('id', $visibleUserIds)->orderBy('name')->get(['id', 'name']),
            'productCatalog' => $this->productCatalog(),
            'filters' => $request->only(['search', 'source', 'status', 'payment_status', 'assigned_to', 'date_from', 'date_to']),
        ]);
    }

    public function store(StoreLeadRequest $request, LeadManagementService $leadManagementService): RedirectResponse
    {
        $lead = $leadManagementService->createManual($request->validated(), Auth::user());

        return redirect()->route('leads.show', $lead)->with('success', 'Lead created successfully.');
    }

    public function show(Lead $lead, StaffDataScopeService $staffDataScope): View
    {
        abort_unless($this->canAccessLead($lead, $staffDataScope), 403);

        return view('admin.leads.show', [
            'lead' => $lead->load(['customer.addresses', 'customer.orders.items', 'order.items', 'order.payments', 'ivrCall', 'assignee', 'product', 'productVariant', 'assignments.assignee', 'followups.user', 'activities.user']),
            'users' => User::query()->whereIn('id', $staffDataScope->visibleUserIds(Auth::user()))->orderBy('name')->get(['id', 'name']),
            'statuses' => $this->leadStatuses(),
        ]);
    }

    public function action(LeadActionRequest $request, Lead $lead, LeadManagementService $leadManagementService, StaffDataScopeService $staffDataScope): RedirectResponse
    {
        abort_unless($this->canAccessLead($lead, $staffDataScope), 403);

        $action = $request->validated('action');
        $this->ensureActionAllowed($action);

        if ($action === 'reassign') {
            abort_unless($staffDataScope->visibleUserIds(Auth::user())->contains((int) $request->validated('assigned_to')), 403);
        }

        $updatedLead = $leadManagementService->handleAction($lead, $action, $request->validated(), Auth::user());

        return redirect()->route('leads.show', $updatedLead)->with('success', 'Lead action saved successfully.');
    }

    private function applySegment($query, string $segment): void
    {
        match ($segment) {
            'new' => $query->where('status', 'new'),
            'assigned' => $query->whereNotNull('assigned_to')->open(),
            'follow-ups' => $query->where('status', 'follow_up'),
            'payment-pending' => $query->where('status', 'payment_pending'),
            'ivr' => $query->where('source', 'ivr'),
            'shopify' => $query->where('source', 'shopify'),
            'converted' => $query->where('status', 'converted'),
            'rejected-cancelled' => $query->whereIn('status', ['rejected', 'cancelled']),
            default => null,
        };
    }

    private function ensureActionAllowed(string $action): void
    {
        $permission = match ($action) {
            'convert' => 'leads.convert',
            'reject', 'cancel' => 'leads.cancel',
            'reassign' => 'leads.assign',
            'follow_up', 'reminder', 'complete_followup' => 'leads.followups.manage',
            default => 'leads.edit',
        };

        abort_unless(PermissionRegistrar::userCan($permission), 403);
    }

    private function canAccessLead(Lead $lead, StaffDataScopeService $staffDataScope): bool
    {
        if ($staffDataScope->canViewAll(Auth::user())) {
            return true;
        }

        $visibleUserIds = $staffDataScope->visibleUserIds(Auth::user());

        return $visibleUserIds->contains((int) $lead->assigned_to)
            || $visibleUserIds->contains((int) $lead->created_by);
    }

    /**
     * @return array<string, string>
     */
    private function leadStatuses(): array
    {
        $statuses = StatusMaster::query()
            ->where('module', 'lead')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->pluck('label', 'code')
            ->all();

        return $statuses ?: Lead::STATUSES;
    }

    private function productCatalog(): array
    {
        $defaultGstRate = (float) app(IntegrationSettingsService::class)->value('product_catalog', 'default_gst_rate', '0');
        $defaultTaxIncluded = app(IntegrationSettingsService::class)->value('product_catalog', 'default_tax_included', 'excluded') === 'included';

        return Product::query()
            ->with(['variants' => fn ($query) => $query->orderBy('name')->orderBy('id')])
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(function (Product $product) use ($defaultGstRate, $defaultTaxIncluded): array {
                $variants = $product->variants
                    ->filter(fn (ProductVariant $variant): bool => $this->variantAvailableForSale($variant))
                    ->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'name' => $variant->name ?: 'Default variant',
                        'sku' => $variant->sku ?: $product->sku,
                        'price' => (float) $variant->price,
                        'quantity' => (int) data_get($variant->meta, 'quantity_available', 0),
                        'available' => true,
                        'gst_rate' => (float) ($variant->gst_rate ?? $product->gst_rate ?? $defaultGstRate),
                        'tax_included' => (bool) ($variant->tax_included ?? $product->tax_included ?? $defaultTaxIncluded),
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
}
