<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SyncShiprocketOrdersJob;
use App\Jobs\SyncShiprocketShipmentJob;
use App\Models\Shipment;
use App\Services\EcommerceChannelService;
use App\Services\ShiprocketApiClient;
use App\Services\ShiprocketDashboardService;
use App\Services\ShiprocketOrderDataTableService;
use App\Services\ShiprocketSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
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
        ShiprocketDashboardService $dashboardService,
        ShiprocketOrderDataTableService $dataTableService,
        EcommerceChannelService $channelService
    ): View|JsonResponse {
        $channelId = $channelService->selectedId($request);

        if (in_array($segment, ['overview', 'dashboard'], true)) {
            return view('admin.shiprocket.dashboard', [
                'metrics' => $dashboardService->metrics($channelId),
                'configured' => $client->configured(),
                'channelOptions' => $channelService->activeOptions(),
                'selectedChannelId' => $channelId,
            ]);
        }

        $stage = $request->string('stage')->toString() ?: $this->stageFromSegment($segment);
        $days = max(1, min((int) $request->input('days', 30), 365));
        if ($request->ajax()) {
            return $dataTableService->response(
                $stage,
                $days,
                trim($request->string('keyword')->toString()),
                trim($request->string('shipment_status')->toString()),
                $channelId
            );
        }

        return view('admin.shiprocket.order-workspace', [
            'tabs' => $this->tabs($days, $channelId),
            'stage' => $stage,
            'days' => $days,
            'channelOptions' => $channelService->activeOptions(),
            'selectedChannelId' => $channelId,
            'configured' => $client->configured(),
            'statusOptions' => $this->statusOptions($stage),
            'webhookQueued' => (bool) config('services.shiprocket.webhook_queue_enabled', true),
            'queueName' => (string) config('services.shiprocket.queue', 'shiprocket'),
            'dataTableUrl' => route('erp.shiprocket.segment', [
                'segment' => 'orders',
                'stage' => $stage,
                'days' => $days,
                'channel_id' => $channelId,
            ]),
        ]);
    }

    public function syncAll(Request $request, ShiprocketSyncService $service): RedirectResponse
    {
        $mode = $this->syncMode($request);
        $limit = max(1, min((int) $request->input('limit', config('services.shiprocket.sync_limit', 100)), 500));

        if ($mode === 'queue') {
            SyncShiprocketOrdersJob::dispatch($limit)
                ->onQueue((string) config('services.shiprocket.queue', 'shiprocket'));

            return back()->with('success', "Shiprocket order and tracking sync queued for up to {$limit} shipments.");
        }

        try {
            $result = $service->syncAll($limit, forceTracking: true);
        } catch (Throwable $exception) {
            return back()->with('error', 'Shiprocket sync failed: '.$exception->getMessage());
        }

        return back()->with('success', "Shiprocket sync complete: {$result['linked']} linked, {$result['tracked']} tracked, {$result['failed']} failed.");
    }

    public function syncShipment(Shipment $shipment, ShiprocketSyncService $service): RedirectResponse
    {
        if (! $shipment->awb_code) {
            return back()->with('error', 'Tracking sync requires an AWB. Run Sync Orders first to link this order with Shiprocket.');
        }

        if ($this->syncMode(request()) === 'queue') {
            SyncShiprocketShipmentJob::dispatch($shipment->id)
                ->onQueue((string) config('services.shiprocket.queue', 'shiprocket'));

            return back()->with('success', 'Tracking refresh queued for AWB '.$shipment->awb_code.'.');
        }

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
    private function tabs(int $days, ?int $channelId): array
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

        return collect($definitions)->map(function (string $label, string $key) use ($days, $channelId): array {
            $query = Shipment::query()
                ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                ->where('created_at', '>=', now()->subDays($days));
            $this->applyStage($query, $key);

            return [
                'key' => $key,
                'label' => $label,
                'count' => $query->count(),
                'url' => route('erp.shiprocket.segment', ['segment' => 'orders', 'stage' => $key, 'days' => $days, 'channel_id' => $channelId]),
            ];
        })->values()->all();
    }

    private function stageFromSegment(string $segment): string
    {
        return in_array($segment, ['new', 'ready-to-ship', 'pickups-manifests', 'in-transit', 'delivered', 'rto', 'all'], true)
            ? $segment
            : 'new';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(string $stage): array
    {
        $statuses = match ($stage) {
            'new' => [ShipmentStatus::Pending, ShipmentStatus::Created],
            'ready-to-ship' => [ShipmentStatus::AwbAssigned],
            'pickups-manifests' => [ShipmentStatus::PickupScheduled, ShipmentStatus::PickedUp],
            'in-transit' => [
                ShipmentStatus::InTransit,
                ShipmentStatus::OutForDelivery,
                ShipmentStatus::Ndr,
                ShipmentStatus::Undelivered,
                ShipmentStatus::Exception,
            ],
            'delivered' => [ShipmentStatus::Delivered],
            'rto' => [ShipmentStatus::Rto, ShipmentStatus::RtoDelivered],
            default => ShipmentStatus::cases(),
        };

        return collect($statuses)->map(fn (ShipmentStatus $status): array => [
            'value' => $status->value,
            'label' => str($status->value)->replace('_', ' ')->title()->toString(),
        ])->values()->all();
    }

    private function syncMode(Request $request): string
    {
        return $request->string('mode')->toString() === 'queue' ? 'queue' : 'direct';
    }
}
