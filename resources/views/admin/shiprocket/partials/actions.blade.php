@php
    $status = $shipment->current_status instanceof \App\Enums\ShipmentStatus
        ? $shipment->current_status
        : \App\Enums\ShipmentStatus::tryFrom((string) $shipment->current_status);
    $primaryAction = $status?->shiprocketActionLabel() ?: 'Track Order';
@endphp
<div class="d-flex justify-content-end align-items-center gap-2">
    <a href="{{ route('shipments.show', $shipment) }}" class="btn btn-sm btn-primary">
        {{ $primaryAction }}
    </a>
    @if (user_can('shipments.manage'))
    <div class="dropdown">
        <button class="btn btn-sm btn-light rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="ti ti-dots"></i>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li>
                <a class="dropdown-item" href="{{ route('shipments.show', $shipment) }}">
                    <i class="ti ti-eye me-2"></i>View shipment
                </a>
            </li>
            @if ($shipment->awb_code)
                <li>
                    <form method="POST" action="{{ route('erp.shiprocket.sync-shipment', $shipment) }}">
                        @csrf
                        <input type="hidden" name="mode" value="direct">
                        <button class="dropdown-item" type="submit" @disabled(! $configured)>
                            <i class="ti ti-refresh me-2"></i>Sync tracking now
                        </button>
                    </form>
                </li>
                <li>
                    <form method="POST" action="{{ route('erp.shiprocket.sync-shipment', $shipment) }}">
                        @csrf
                        <input type="hidden" name="mode" value="queue">
                        <button class="dropdown-item" type="submit" @disabled(! $configured)>
                            <i class="ti ti-clock-play me-2"></i>Queue tracking sync
                        </button>
                    </form>
                </li>
            @endif
        </ul>
    </div>
    @endif
</div>
