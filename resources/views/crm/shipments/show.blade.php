@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Shipment Detail</title>
    @endpush

    @php
        $status = $shipment->current_status instanceof \BackedEnum ? $shipment->current_status->value : $shipment->current_status;
    @endphp

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">Shipment {{ $shipment->awb_code ?? $shipment->shipment_id }}</h4>
                        <h6>{{ $shipment->courier_name ?? 'Courier pending' }} / {{ str($status)->replace('_', ' ')->title() }}</h6>
                    </div>
                </div>
                <div class="page-btn">
                    <a href="{{ route('orders.show', $shipment->order) }}" class="btn btn-light">Order Detail</a>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Shiprocket IDs</h5></div>
                        <div class="card-body">
                            <p><strong>Order ID:</strong> {{ $shipment->shiprocket_order_id ?? '-' }}</p>
                            <p><strong>Shipment ID:</strong> {{ $shipment->shipment_id ?? '-' }}</p>
                            <p><strong>AWB:</strong> {{ $shipment->awb_code ?? '-' }}</p>
                            <p><strong>Courier:</strong> {{ $shipment->courier_name ?? '-' }}</p>
                            <p><strong>Pickup:</strong> {{ $shipment->pickup_scheduled_at?->format('d M Y h:i A') ?? '-' }}</p>
                            <p><strong>Expected delivery:</strong> {{ $shipment->expected_delivery_date?->format('d M Y') ?? '-' }}</p>
                            <p><strong>Last API sync:</strong> {{ $shipment->last_synced_at?->format('d M Y h:i A') ?? 'Never' }}</p>
                            @if ($shipment->sync_error)
                                <div class="alert alert-danger py-2">{{ $shipment->sync_error }}</div>
                            @endif
                            @if ($shipment->tracking_url)
                                <a href="{{ $shipment->tracking_url }}" class="btn btn-outline-primary w-100" target="_blank">Open Tracking</a>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Movement History</h5></div>
                        <div class="card-body">
                            @forelse ($shipment->trackingEvents as $event)
                                <div class="border-start border-2 ps-3 pb-3">
                                    <strong>{{ str($event->status)->replace('_', ' ')->title() }}</strong>
                                    <div class="text-muted small">{{ $event->location ?? 'Location pending' }} / {{ $event->event_time?->format('d M Y h:i A') }}</div>
                                    <div>{{ $event->courier_remark }}</div>
                                </div>
                            @empty
                                <p class="text-muted mb-0">No tracking events stored yet.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
