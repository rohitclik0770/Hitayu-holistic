<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchaseOrderRequest;
use App\Models\PurchaseOrder;
use App\Services\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const SEGMENT_PERMISSIONS = [
        'generate' => 'inventory.po.generate',
        'pending' => 'inventory.po.pending',
        'generated' => 'inventory.po.generated',
        'partial' => 'inventory.po.partial',
        'complete' => 'inventory.po.complete',
        'purchases' => 'inventory.po.purchases',
    ];

    public function index(Request $request, string $segment, PurchaseOrderService $service): View
    {
        $segment = array_key_exists($segment, self::SEGMENT_PERMISSIONS) ? $segment : 'purchases';
        abort_unless(user_can(self::SEGMENT_PERMISSIONS[$segment]), 403);

        return view('admin.purchase-orders.index', $service->data($request, $segment));
    }

    public function store(StorePurchaseOrderRequest $request, PurchaseOrderService $service): RedirectResponse
    {
        $service->create($request->validated());

        return redirect()->route('erp.purchase-orders.index', 'pending')->with('success', 'Purchase order submitted for approval.');
    }

    public function approve(PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        abort_unless(user_can('inventory.po.pending'), 403);

        $service->approve($purchaseOrder);

        return back()->with('success', "Purchase order {$purchaseOrder->po_number} approved.");
    }

    public function cancel(PurchaseOrder $purchaseOrder, PurchaseOrderService $service): RedirectResponse
    {
        abort_unless(user_can('inventory.po.pending'), 403);

        $service->cancel($purchaseOrder);

        return back()->with('success', "Purchase order {$purchaseOrder->po_number} cancelled.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        abort_unless(user_can([
            'inventory.po.pending', 'inventory.po.generated', 'inventory.po.partial',
            'inventory.po.complete', 'inventory.po.purchases',
        ]), 403);

        $purchaseOrder->load(['vendor', 'items.product', 'items.variant', 'creator', 'approver']);

        return view('admin.purchase-orders.show', ['purchaseOrder' => $purchaseOrder]);
    }
}
