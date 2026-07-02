@extends('admin.layouts.app')

@section('page-title', 'Shiprocket')
@section('page-subtitle', '')

@section('page-actions')
    @include('admin.partials.channel-filter-action', [
        'action' => route('erp.shiprocket.segment', 'overview'),
        'selectId' => 'shiprocketOverviewChannel',
        'selectedChannelId' => $selectedChannelId,
        'channelOptions' => $channelOptions,
    ])
    <a href="{{ route('erp.shiprocket.segment', ['segment' => 'orders', 'channel_id' => $selectedChannelId]) }}" class="btn btn-outline-primary">
        <i class="ti ti-package me-1"></i>View Orders
    </a>
    @if (user_can('shipments.manage'))
        <form method="POST" action="{{ route('erp.shiprocket.sync-all') }}">
            @csrf
            <button class="btn btn-primary" type="submit" @disabled(! $configured)>
                <i class="ti ti-refresh me-1"></i>Sync Orders
            </button>
        </form>
    @endif
@endsection

@section('content')
    <style>
        .sr-dashboard-card {
            border: 0;
            border-radius: 18px;
            box-shadow: 0 8px 24px rgba(30, 41, 59, .08);
        }
        .sr-dashboard-tint {
            background: linear-gradient(135deg, #f2efff 0%, #e8e6ff 100%);
        }
        .sr-dashboard-green {
            background: linear-gradient(135deg, #e8f8ed 0%, #ccefd6 100%);
        }
        .sr-metric-icon {
            width: 76px;
            height: 76px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            background: rgba(255, 255, 255, .85);
            color: var(--bs-primary);
            font-size: 34px;
        }
        .sr-number-box {
            min-width: 74px;
            padding: 18px 12px;
            border: 1px solid #dedbe9;
            border-radius: 14px;
            background: rgba(255, 255, 255, .78);
            text-align: center;
            font-size: 19px;
            font-weight: 700;
        }
        .sr-dashboard-card .card-body {
            padding: 28px;
        }
    </style>

    @unless ($configured)
        <div class="alert alert-warning">
            Add the Shiprocket API credentials to enable live synchronization. Existing CRM shipment data is shown below.
        </div>
    @endunless

    <div class="row g-4">
        <div class="col-xl-4">
            <div class="card sr-dashboard-card sr-dashboard-tint h-100">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="sr-metric-icon"><i class="ti ti-clipboard-list"></i></div>
                    <div>
                        <p class="mb-1 fs-16">Today's Orders</p>
                        <h2 class="mb-2">{{ number_format($metrics['today_orders']) }}</h2>
                        <span class="text-muted">Yesterday <strong>{{ number_format($metrics['yesterday_orders']) }}</strong></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-8">
            <div class="card sr-dashboard-card sr-dashboard-tint h-100">
                <div class="card-body">
                    <h5 class="mb-4">Shipment Details</h5>
                    <div class="row g-3 text-center">
                        @foreach ([
                            ['Total Shipments', 'total_shipments'],
                            ['Pickup Pending', 'pickup_pending'],
                            ['In-Transit', 'in_transit'],
                            ['Delivered', 'delivered'],
                            ['NDR Pending', 'ndr_pending'],
                            ['RTO', 'rto'],
                        ] as [$label, $key])
                            <div class="col-6 col-md-4 col-xl-2">
                                <div class="sr-number-box mx-auto">{{ number_format($metrics[$key]) }}</div>
                                <div class="mt-2 fw-semibold">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card sr-dashboard-card sr-dashboard-green h-100">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="sr-metric-icon"><i class="ti ti-currency-rupee"></i></div>
                    <div>
                        <p class="mb-1 fs-16">Today's Revenue</p>
                        <h2 class="mb-2">₹{{ number_format($metrics['today_revenue'], 2) }}</h2>
                        <span class="text-muted">Yesterday <strong>₹{{ number_format($metrics['yesterday_revenue'], 2) }}</strong></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-8">
            <div class="card sr-dashboard-card h-100">
                <div class="card-body">
                    <h5 class="mb-4">NDR Details</h5>
                    <div class="row g-3 text-center">
                        @foreach ([
                            ['Total NDR', $metrics['total_ndr']],
                            ['Your Reattempt Request', 0],
                            ['Buyer Reattempt Request', 0],
                            ['NDR Delivered', $metrics['ndr_delivered']],
                        ] as [$label, $value])
                            <div class="col-6 col-md-3">
                                <div class="sr-number-box mx-auto">{{ number_format($value) }}</div>
                                <div class="mt-2 fw-semibold">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card sr-dashboard-card sr-dashboard-tint h-100">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="sr-metric-icon"><i class="ti ti-truck-delivery"></i></div>
                    <div>
                        <span class="badge bg-white text-muted mb-3">Last 30 days</span>
                        <p class="mb-1 fs-16">Average Shipping Cost</p>
                        <h2 class="mb-0">₹{{ number_format($metrics['average_shipping_cost'], 2) }}</h2>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-8">
            <div class="card sr-dashboard-card h-100">
                <div class="card-body">
                    <h5 class="mb-4">COD Status</h5>
                    <div class="row g-3 text-center">
                        @foreach ([
                            ['Total COD (Last 30 Days)', $metrics['cod_total']],
                            ['COD Available', $metrics['cod_available']],
                            ['COD Pending (Greater than 8 days)', $metrics['cod_pending']],
                            ['Last COD Remitted', 0],
                        ] as [$label, $value])
                            <div class="col-6 col-md-3">
                                <div class="sr-number-box mx-auto">₹{{ number_format($value, 0) }}</div>
                                <div class="mt-2 fw-semibold">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
