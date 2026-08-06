<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\DestroyWarehouseRequest;
use App\Http\Requests\StoreWarehouseRequest;
use App\Models\Warehouse;
use App\Services\WarehouseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function __invoke(Request $request, WarehouseService $warehouseService): View
    {
        abort_unless(user_can('masters.warehouse'), 403);

        return view('admin.warehouses.index', $warehouseService->data($request));
    }

    public function store(StoreWarehouseRequest $request): RedirectResponse
    {
        Warehouse::create($this->warehouseValues($request->validated()));

        return back()->with('success', 'Warehouse added successfully.');
    }

    public function update(StoreWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($this->warehouseValues($request->validated()));

        return back()->with('success', 'Warehouse updated successfully.');
    }

    public function destroy(DestroyWarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->delete();

        return back()->with('success', 'Warehouse removed successfully.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function warehouseValues(array $data): array
    {
        return [
            'name' => $data['name'],
            'code' => $data['code'],
            'pickup_location' => $data['pickup_location'] ?? null,
            'pincode' => $data['pincode'] ?? null,
            'is_active' => $data['is_active'] ?? true,
        ];
    }
}
