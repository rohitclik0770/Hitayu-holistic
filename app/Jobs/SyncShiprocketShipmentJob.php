<?php

namespace App\Jobs;

use App\Models\Shipment;
use App\Services\IntegrationSettingsService;
use App\Services\ShiprocketSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncShiprocketShipmentJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public int $shipmentId) {}

    public function handle(ShiprocketSyncService $service): void
    {
        if (! app(IntegrationSettingsService::class)->enabled(
            'shiprocket',
            'sync_enabled',
            (bool) config('services.shiprocket.sync_enabled', false),
        )) {
            return;
        }

        $shipment = Shipment::find($this->shipmentId);

        if ($shipment) {
            try {
                $service->syncShipment($shipment);
            } catch (Throwable $exception) {
                $shipment->forceFill([
                    'last_synced_at' => now(),
                    'sync_error' => str($exception->getMessage())->limit(1000),
                ])->save();

                throw $exception;
            }
        }
    }
}
