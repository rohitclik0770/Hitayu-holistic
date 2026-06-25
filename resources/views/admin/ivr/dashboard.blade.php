@extends('admin.layouts.app')

@section('page-title', 'IVR Calling')
@section('page-subtitle', 'Call activity, agent availability and customer outcomes.')

@section('page-actions')
    <a href="{{ route('ecommerce.calling-queue') }}" class="btn btn-primary"><i class="ti ti-headset me-1"></i>Open Calling Queue</a>
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <div class="row g-4 mb-4">
        <div class="col-xl-5">
            <div class="card channel-hero h-100" style="--channel-start:#0891b2;--channel-end:#2563eb">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="channel-hero-icon"><i class="ti ti-headset"></i></div>
                    <div>
                        <p class="mb-1 opacity-75">Today's Call Activity</p>
                        <h2 class="text-white mb-2">{{ number_format($metrics['today_calls']) }} calls</h2>
                        <span>{{ number_format($metrics['answered']) }} answered · {{ number_format($metrics['missed']) }} missed</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="row g-3">
                @foreach ([
                    ['Open Calls', 'open_calls', 'ti ti-phone-ringing'],
                    ['Handled Today', 'handled_today', 'ti ti-phone-check'],
                    ['Available Agents', 'available_agents', 'ti ti-user-check'],
                    ['Avg. Duration', 'average_duration', 'ti ti-clock'],
                ] as [$label, $key, $icon])
                    <div class="col-6 col-lg-3">
                        <div class="card channel-stat h-100">
                            <div class="card-body">
                                <div class="channel-stat-icon"><i class="{{ $icon }}"></i></div>
                                <h3>{{ number_format($metrics[$key]) }}{{ $key === 'average_duration' ? 's' : '' }}</h3>
                                <span class="text-muted">{{ $label }}</span>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        @foreach ([
            ['Pay Now', 'pay_now', 'ti ti-credit-card-pay'],
            ['Pay Later', 'pay_later', 'ti ti-calendar-dollar'],
            ['Follow-ups', 'follow_ups', 'ti ti-calendar-time'],
            ['Cancelled', 'cancelled', 'ti ti-phone-off'],
        ] as [$label, $key, $icon])
            <div class="col-6 col-xl-3">
                <div class="card channel-stat h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <div class="channel-stat-icon"><i class="{{ $icon }}"></i></div>
                        <div><h3 class="mt-0">{{ number_format($metrics[$key]) }}</h3><span class="text-muted">{{ $label }} today</span></div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-5">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <h5 class="mb-3">Agent Availability</h5>
                    @forelse ($agents as $agent)
                        <div class="d-flex align-items-center justify-content-between border-bottom py-3">
                            <div>
                                <div class="fw-semibold">{{ $agent->user?->name ?? 'Unassigned agent' }}</div>
                                <span class="small text-muted">{{ $agent->executive_number ?? 'Number pending' }}</span>
                            </div>
                            <div class="text-end">
                                <span class="badge {{ $agent->is_available ? 'bg-success-transparent text-success' : 'bg-secondary-transparent text-secondary' }}">
                                    {{ $agent->is_available ? 'Available' : 'Offline' }}
                                </span>
                                <div class="small text-muted mt-1">{{ $agent->open_calls_count }} open calls</div>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No IVR agents configured.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Recent Calls</h5>
                        <a href="{{ route('ecommerce.calling-queue') }}">View queue</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table channel-table align-middle mb-0">
                            <thead><tr><th>Customer</th><th>Agent</th><th>Status</th><th>Duration</th><th>Started</th></tr></thead>
                            <tbody>
                                @forelse ($recentCalls as $call)
                                    <tr>
                                        <td><div class="fw-semibold">{{ $call->customer?->name ?? $call->customer_number ?? 'Unknown' }}</div></td>
                                        <td>{{ $call->assignee?->name ?? 'Unassigned' }}</td>
                                        <td><span class="badge bg-primary-transparent text-primary">{{ str($call->status ?: 'received')->replace('_', ' ')->title() }}</span></td>
                                        <td>{{ number_format((int) $call->duration_seconds) }}s</td>
                                        <td>{{ $call->started_at?->format('d M, h:i A') ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">No IVR calls received yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
