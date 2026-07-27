<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMrnRequest;
use App\Models\Mrn;
use App\Models\Vendor;
use App\Services\MrnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MrnController extends Controller
{
    public function index(Request $request, MrnService $service): View
    {
        abort_unless(user_can('inventory.po.mrn'), 403);

        return view('admin.mrn.index', $service->data($request));
    }

    public function store(StoreMrnRequest $request, MrnService $service): RedirectResponse
    {
        $mrn = $service->create($request->validated());

        return redirect()->route('erp.purchase-orders.index', 'purchases')->with('success', "MRN {$mrn->mrn_number} recorded and stock updated.");
    }

    public function productWise(Request $request, MrnService $service): View
    {
        abort_unless(user_can('inventory.po.mrn_product_wise'), 403);

        return view('admin.mrn.product-wise', $service->productWise($request));
    }

    public function show(Mrn $mrn): View
    {
        abort_unless(user_can(['inventory.po.mrn', 'inventory.po.mrn_product_wise']), 403);

        $mrn->load(['vendor', 'warehouse', 'purchaseOrder', 'items.product', 'items.variant', 'items.purchaseOrderItem']);

        return view('admin.mrn.show', ['mrn' => $mrn]);
    }

    public function vendorOpenPurchaseOrders(Vendor $vendor, MrnService $service): JsonResponse
    {
        abort_unless(user_can('inventory.po.mrn'), 403);

        $purchaseOrders = $service->openPurchaseOrders($vendor)->map(fn ($po): array => [
            'id' => $po->id,
            'po_number' => $po->po_number,
            'items' => $po->items->map(fn ($item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->product?->name,
                'variant_name' => $item->variant?->name,
                'sku' => $item->variant?->sku,
                'qty' => $item->qty,
                'received_qty' => $item->received_qty,
                'pending_qty' => $item->pendingQty(),
                'price' => $item->price,
            ])->values()->all(),
        ]);

        return response()->json(['purchase_orders' => $purchaseOrders]);
    }
}
