@extends('admin.layouts.app')

@section('page-title', 'Shiprocket Orders')
@section('page-subtitle', 'Live shipment stages, AWB tracking scans, delivery exceptions and RTO movement.')

@section('page-actions')
    @if (user_can('shipments.manage'))
    <form method="POST" action="{{ route('erp.shiprocket.sync-all') }}">
        @csrf
        <button class="btn btn-primary" type="submit" @disabled(! $configured)>
            <i class="ti ti-refresh me-1"></i>Sync Shiprocket
        </button>
    </form>
    @endif
@endsection

@section('content')
    @unless ($configured)
        <div class="alert alert-warning">
            Add <code>SHIPROCKET_EMAIL</code> and <code>SHIPROCKET_PASSWORD</code> to enable live API sync. Stored shipment data remains visible.
        </div>
    @endunless

    <div class="card mb-3">
        <div class="card-body pb-0">
            <div class="d-flex flex-wrap gap-4 border-bottom">
                @foreach ($tabs as $tab)
                    <a href="{{ $tab['url'] }}"
                        class="pb-3 text-decoration-none {{ $stage === $tab['key'] ? 'text-primary border-bottom border-3 border-primary fw-semibold' : 'text-muted' }}">
                        {{ $tab['label'] }}
                        <span class="badge rounded-pill {{ $stage === $tab['key'] ? 'bg-primary' : 'bg-light text-muted' }}">{{ $tab['count'] }}</span>
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('erp.shiprocket.segment', 'orders') }}" class="row g-2 py-3 align-items-center">
                <input type="hidden" name="stage" value="{{ $stage }}">
                <div class="col-lg-3">
                    <select class="form-select" name="days">
                        @foreach ([7 => 'Last 7 days', 30 => 'Last 30 days', 60 => 'Last 60 days', 90 => 'Last 90 days', 365 => 'Last year'] as $value => $label)
                            <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-7">
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
                        <input class="form-control" name="search" value="{{ $search }}"
                            placeholder="Search AWB, Order ID, customer, mobile or email">
                    </div>
                </div>
                <div class="col-lg-2 d-grid">
                    <button class="btn btn-outline-primary" type="submit">Apply Filters</button>
                </div>
            </form>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-2">
        <p class="mb-0 text-muted">{{ number_format($shipments->total()) }} orders for the selected period</p>
        <span class="small text-muted">API polling now · webhook-ready</span>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>Order</th>
                            <th>Shipment</th>
                            <th>Customer</th>
                            <th>Status</th>
                            <th>Tracking Progress</th>
                            <th>Last Update</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shipments as $shipment)
                            @php
                                $status = $shipment->current_status instanceof \BackedEnum ? $shipment->current_status->value : (string) $shipment->current_status;
                                $stageIndex = match ($status) {
                                    'pending', 'created' => 0,
                                    'awb_assigned', 'pickup_scheduled' => 1,
                                    'picked_up', 'in_transit' => 2,
                                    'out_for_delivery', 'ndr', 'undelivered', 'exception' => 3,
                                    'delivered', 'rto', 'rto_delivered', 'cancelled' => 4,
                                    default => 0,
                                };
                                $statusClass = match ($status) {
                                    'delivered' => 'success',
                                    'rto', 'rto_delivered', 'ndr', 'undelivered', 'exception' => 'danger',
                                    'out_for_delivery' => 'warning',
                                    'cancelled' => 'secondary',
                                    default => 'info',
                                };
                            @endphp
                            <tr>
                                <td>
                                    <a class="fw-semibold" href="{{ route('orders.show', $shipment->order) }}">
                                        {{ $shipment->order?->order_number ?? '-' }}
                                    </a>
                                    <div class="small text-muted">SR #{{ $shipment->shiprocket_order_id ?? '-' }}</div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $shipment->awb_code ?? 'AWB pending' }}</div>
                                    <div class="small text-muted">{{ $shipment->courier_name ?? 'Courier pending' }}</div>
                                </td>
                                <td>
                                    <div>{{ $shipment->order?->customer?->name ?? 'Guest' }}</div>
                                    <div class="small text-muted">{{ $shipment->order?->customer?->phone ?? $shipment->order?->customer?->email ?? '-' }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $statusClass }}-transparent text-{{ $statusClass }}">
                                        {{ str($shipment->current_shipping_status ?: $status)->replace('_', ' ')->title() }}
                                    </span>
                                    @if ($shipment->shiprocket_status_id)
                                        <div class="small text-muted mt-1">SR status {{ $shipment->shiprocket_status_id }}</div>
                                    @endif
                                    @if ($shipment->sync_error)
                                        <div class="small text-danger mt-1" title="{{ $shipment->sync_error }}">Last sync failed</div>
                                    @endif
                                </td>
                                <td style="min-width: 230px">
                                    <div class="d-flex align-items-center gap-1">
                                        @foreach (['New', 'Ready', 'Transit', 'OFD', 'Done'] as $index => $label)
                                            <div class="text-center flex-fill">
                                                <div class="rounded-pill {{ $index <= $stageIndex ? 'bg-primary' : 'bg-light' }}" style="height: 5px"></div>
                                                <span class="text-muted" style="font-size: 10px">{{ $label }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                </td>
                                <td>
                                    <div>{{ $shipment->current_status_at?->format('d M Y, h:i A') ?? '-' }}</div>
                                    <div class="small text-muted">Synced {{ $shipment->last_synced_at?->diffForHumans() ?? 'never' }}</div>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-1">
                                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('shipments.show', $shipment) }}">Details</a>
                                        @if ($shipment->awb_code && user_can('shipments.manage'))
                                            <form method="POST" action="{{ route('erp.shiprocket.sync-shipment', $shipment) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-primary" type="submit" @disabled(! $configured)>Refresh</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">
                                    No shipments found in this stage. Run Shiprocket sync after adding the API credentials.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="mt-3">
        {{ $shipments->links() }}
    </div>
@endsection
