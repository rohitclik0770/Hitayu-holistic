<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\ShiprocketApiClient;
use App\Services\ShiprocketDashboardService;
use App\Services\ShiprocketSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class ShiprocketOrderController extends Controller
{
    public function index(
        string $segment,
        Request $request,
        ShiprocketApiClient $client,
        ShiprocketDashboardService $dashboardService
    ): View {
        if (in_array($segment, ['overview', 'dashboard'], true)) {
            return view('admin.shiprocket.dashboard', [
                'metrics' => $dashboardService->metrics(),
                'configured' => $client->configured(),
            ]);
        }

        $stage = $request->string('stage')->toString() ?: $this->stageFromSegment($segment);
        $days = max(1, min((int) $request->input('days', 30), 365));
        $search = trim($request->string('search')->toString());

        $query = Shipment::query()
            ->with(['order.customer', 'order.items', 'order.shippingAddress'])
            ->where('created_at', '>=', now()->subDays($days))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('awb_code', 'like', "%{$search}%")
                        ->orWhere('shipment_id', 'like', "%{$search}%")
                        ->orWhere('shiprocket_order_id', 'like', "%{$search}%")
                        ->orWhereHas('order', fn (Builder $order) => $order
                            ->where('order_number', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn (Builder $customer) => $customer
                                ->where('name', 'like', "%{$search}%")
                                ->orWhere('phone', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%")));
                });
            });

        $this->applyStage($query, $stage);

        $shipments = $query->latest('current_status_at')->latest()->paginate(25)->withQueryString();
        $tabs = $this->tabs($days, $search);

        return view('admin.shiprocket.order-workspace', [
            'shipments' => $shipments,
            'tabs' => $tabs,
            'stage' => $stage,
            'days' => $days,
            'search' => $search,
            'configured' => $client->configured(),
        ]);
    }

    public function syncAll(Request $request, ShiprocketSyncService $service): RedirectResponse
    {
        try {
            $result = $service->syncAll((int) $request->input('limit', config('services.shiprocket.sync_limit', 100)));
        } catch (Throwable $exception) {
            return back()->with('error', 'Shiprocket sync failed: '.$exception->getMessage());
        }

        return back()->with('success', "Shiprocket sync complete: {$result['linked']} linked, {$result['tracked']} tracked, {$result['failed']} failed.");
    }

    public function syncShipment(Shipment $shipment, ShiprocketSyncService $service): RedirectResponse
    {
        try {
            $service->syncShipment($shipment);
        } catch (Throwable $exception) {
            return back()->with('error', 'Tracking refresh failed: '.$exception->getMessage());
        }

        return back()->with('success', 'Tracking refreshed for AWB '.$shipment->awb_code.'.');
    }

    /**
     * @param  Builder<Shipment>  $query
     */
    private function applyStage(Builder $query, string $stage): void
    {
        $statuses = match ($stage) {
            'new' => [ShipmentStatus::Pending->value, ShipmentStatus::Created->value],
            'ready-to-ship' => [ShipmentStatus::AwbAssigned->value],
            'pickups-manifests' => [ShipmentStatus::PickupScheduled->value, ShipmentStatus::PickedUp->value],
            'in-transit' => [ShipmentStatus::InTransit->value, ShipmentStatus::OutForDelivery->value, ShipmentStatus::Ndr->value, ShipmentStatus::Undelivered->value, ShipmentStatus::Exception->value],
            'delivered' => [ShipmentStatus::Delivered->value],
            'rto' => [ShipmentStatus::Rto->value, ShipmentStatus::RtoDelivered->value],
            default => [],
        };

        if ($statuses !== []) {
            $query->whereIn('current_status', $statuses);
        }
    }

    /**
     * @return list<array{key: string, label: string, count: int, url: string}>
     */
    private function tabs(int $days, string $search): array
    {
        $definitions = [
            'new' => 'New',
            'ready-to-ship' => 'Ready To Ship',
            'pickups-manifests' => 'Pickups & Manifests',
            'in-transit' => 'In Transit',
            'delivered' => 'Delivered',
            'rto' => 'RTO',
            'all' => 'All',
        ];

        return collect($definitions)->map(function (string $label, string $key) use ($days, $search): array {
            $query = Shipment::query()->where('created_at', '>=', now()->subDays($days));
            $this->applyStage($query, $key);

            return [
                'key' => $key,
                'label' => $label,
                'count' => $query->count(),
                'url' => route('erp.shiprocket.segment', ['segment' => 'orders', 'stage' => $key, 'days' => $days, 'search' => $search ?: null]),
            ];
        })->values()->all();
    }

    private function stageFromSegment(string $segment): string
    {
        return in_array($segment, ['new', 'ready-to-ship', 'pickups-manifests', 'in-transit', 'delivered', 'rto', 'all'], true)
            ? $segment
            : 'new';
    }
}
