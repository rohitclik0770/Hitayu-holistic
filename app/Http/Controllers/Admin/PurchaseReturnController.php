<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePurchaseReturnRequest;
use App\Models\Mrn;
use App\Models\PurchaseReturn;
use App\Models\Vendor;
use App\Services\PurchaseReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class PurchaseReturnController extends Controller
{
    public function index(Request $request, PurchaseReturnService $service): View
    {
        abort_unless(user_can('inventory.purchase_return.challan'), 403);

        return view('admin.purchase-returns.index', [
            'purchaseReturns' => PurchaseReturn::query()->with(['vendor', 'mrn', 'items'])->latest('return_date')->get(),
        ]);
    }

    public function create(): View
    {
        abort_unless(user_can('inventory.purchase_return.add'), 403);

        return view('admin.purchase-returns.create', [
            'vendors' => Vendor::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(StorePurchaseReturnRequest $request, PurchaseReturnService $service): RedirectResponse
    {
        try {
            $purchaseReturn = $service->create($request->validated());
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('erp.purchase-returns.show', $purchaseReturn)->with('success', "Purchase return {$purchaseReturn->return_number} recorded.");
    }

    public function show(PurchaseReturn $purchaseReturn): View
    {
        abort_unless(user_can('inventory.purchase_return.challan'), 403);

        $purchaseReturn->load([
            'vendor',
            'mrn.warehouse',
            'items.product',
            'items.variant',
            'items.mrnItem.purchaseOrderItem',
        ]);

        return view('admin.purchase-returns.show', ['purchaseReturn' => $purchaseReturn]);
    }

    public function vendorMrns(Vendor $vendor, PurchaseReturnService $service): JsonResponse
    {
        abort_unless(user_can('inventory.purchase_return.add'), 403);

        $mrns = $service->returnableMrnsForVendor($vendor)->map(fn (Mrn $mrn): array => [
            'id' => $mrn->id,
            'mrn_number' => $mrn->mrn_number,
            'invoice_no' => $mrn->invoice_no,
        ]);

        return response()->json(['mrns' => $mrns]);
    }

    public function mrnReturnableItems(Mrn $mrn, PurchaseReturnService $service): JsonResponse
    {
        abort_unless(user_can('inventory.purchase_return.add'), 403);

        return response()->json(['items' => $service->returnableItems($mrn)]);
    }
}
