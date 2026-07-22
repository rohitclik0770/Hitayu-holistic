<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ShipmentStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SyncShiprocketOrdersJob;
use App\Jobs\SyncShiprocketShipmentJob;
use App\Models\Shipment;
use App\Services\EcommerceChannelService;
use App\Services\IntegrationSettingsService;
use App\Services\ShiprocketApiClient;
use App\Services\ShiprocketDashboardService;
use App\Services\ShiprocketOrderDataTableService;
use App\Services\ShiprocketStageFilter;
use App\Services\ShiprocketSyncService;
use App\Services\StaffDataScopeService;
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
        ShiprocketStageFilter $stageFilter,
        EcommerceChannelService $channelService,
        StaffDataScopeService $staffDataScope
    ): View|JsonResponse {
        $channelId = $channelService->selectedId($request);

        if (in_array($segment, ['overview', 'dashboard'], true)) {
            abort_unless(user_can('dashboard.shiprocket'), 403);

            return view('admin.shiprocket.dashboard', [
                'metrics' => $dashboardService->metrics($channelId),
                'configured' => $client->configured(),
                'channelOptions' => $channelService->activeOptions(),
                'selectedChannelId' => $channelId,
            ]);
        }

        abort_unless(user_can('shipments.view'), 403);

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
            'tabs' => $this->tabs($days, $channelId, $stageFilter, $staffDataScope),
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
        abort_unless(user_can('shipments.manage'), 403);

        $mode = $this->syncMode($request);
        $limit = max(1, min((int) $request->input('limit', config('services.shiprocket.sync_limit', 100)), 500));

        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'sync_enabled',
            (bool) config('services.shiprocket.sync_enabled', false),
        )) {
            return back()->with('warning', 'Shiprocket order and tracking sync is disabled from Integration Settings.');
        }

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
        abort_unless(user_can('shipments.manage'), 403);
        abort_unless($this->canAccessShipment($shipment), 403);

        if (! $shipment->awb_code) {
            return back()->with('error', 'Tracking sync requires an AWB. Run Sync Orders first to link this order with Shiprocket.');
        }

        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'sync_enabled',
            (bool) config('services.shiprocket.sync_enabled', false),
        )) {
            return back()->with('warning', 'Shiprocket order and tracking sync is disabled from Integration Settings.');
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
    private function applyStage(Builder $query, string $stage, ShiprocketStageFilter $stageFilter): void
    {
        $stageFilter->apply($query, $stage);
    }

    /**
     * @return list<array{key: string, label: string, count: int, url: string}>
     */
    private function tabs(int $days, ?int $channelId, ShiprocketStageFilter $stageFilter, StaffDataScopeService $staffDataScope): array
    {
        $definitions = ShipmentStatus::shiprocketStages();

        return collect($definitions)->map(function (string $label, string $key) use ($days, $channelId, $stageFilter, $staffDataScope): array {
            $query = Shipment::query()
                ->whereHas('order', fn (Builder $order): Builder => $staffDataScope->applyAssignedScope($order, 'orders', createdColumn: null))
                ->when($channelId, fn (Builder $query, int $channelId): Builder => $query->where('channel_id', $channelId))
                ->where('created_at', '>=', now()->subDays($days));
            $this->applyStage($query, $key, $stageFilter);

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
        return array_key_exists($segment, ShipmentStatus::shiprocketStages())
            ? $segment
            : 'new';
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statusOptions(string $stage): array
    {
        $statuses = ShipmentStatus::forShiprocketStage($stage) ?: ShipmentStatus::cases();

        return collect($statuses)->map(fn (ShipmentStatus $status): array => [
            'value' => $status->value,
            'label' => $status->shiprocketLabel(),
        ])->values()->all();
    }

    private function syncMode(Request $request): string
    {
        return $request->string('mode')->toString() === 'queue' ? 'queue' : 'direct';
    }

    private function canAccessShipment(Shipment $shipment): bool
    {
        $shipment->loadMissing('order');
        $order = $shipment->order;

        if (! $order) {
            return false;
        }

        $staffDataScope = app(StaffDataScopeService::class);

        return $staffDataScope->canViewAll(request()->user())
            || $staffDataScope->visibleUserIds(request()->user())->contains((int) $order->assigned_to);
    }
}
