    <div class="row g-4 mb-4">
        <div class="col-xl-5">
            <div class="card channel-hero h-100" style="--channel-start:#0891b2;--channel-end:var(--bs-primary)">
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
                    ['Handled Today', 'handled_today', 'ti ti-phone-check'],
                    ['Available Executives', 'available_agents', 'ti ti-user-check'],
                    ['Avg. Duration', 'average_duration', 'ti ti-clock'],
                ] as [$label, $key, $icon])
                    <div class="col-6 col-lg-4">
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
            ['Answered Calls', 'answered', 'ti ti-phone-check', 'success'],
            ['Missed Calls', 'missed', 'ti ti-phone-x', 'danger'],
            ['Follow-ups', 'follow_ups', 'ti ti-calendar-time', 'warning'],
            ['Cancelled', 'cancelled', 'ti ti-phone-off', 'secondary'],
        ] as [$label, $key, $icon, $color])
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="avatar avatar-lg rounded-3 bg-{{ $color }} bg-opacity-10 text-{{ $color }}">
                            <i class="{{ $icon }} fs-3"></i>
                        </span>
                        <div>
                            <h3 class="mt-0 mb-1">{{ number_format($metrics[$key]) }}</h3>
                            <span class="text-muted">{{ $label }} today</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4">
        <div class="col-xl-7">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                        <div>
                            <h5 class="mb-1">Executive Performance</h5>
                        </div>
                        <span class="badge bg-primary-transparent text-primary">{{ number_format($metrics['total_agents']) }} executives</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table channel-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Executive</th>
                                    <th class="text-end">Open</th>
                                    <th class="text-end">Answered</th>
                                    <th class="text-end">Missed</th>
                                    <th class="text-end">Handled</th>
                                    <th class="text-end">Avg</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($executiveStats as $agent)
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="avatar avatar-sm rounded-circle bg-light text-primary">
                                                    <i class="ti ti-user"></i>
                                                </span>
                                                <div>
                                                    <div class="fw-semibold">{{ $agent->user?->name ?? 'Unassigned executive' }}</div>
                                                    <div class="text-muted small">{{ $agent->executive_number ?: 'Number pending' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">{{ number_format($agent->open_calls_count) }}</td>
                                        <td class="text-end text-success fw-semibold">{{ number_format($agent->answered_calls_count) }}</td>
                                        <td class="text-end text-danger fw-semibold">{{ number_format($agent->missed_calls_count) }}</td>
                                        <td class="text-end">{{ number_format($agent->handled_calls_count) }}</td>
                                        <td class="text-end">{{ number_format((int) $agent->average_duration_seconds) }}s</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center text-muted py-4">No IVR staff executives configured.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-5">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <h5 class="mb-3">Executive Availability</h5>
                    @forelse ($agents as $agent)
                        <div class="d-flex align-items-center justify-content-between border-bottom py-3">
                            <div>
                                <div class="fw-semibold">{{ $agent->user?->name ?? 'Unassigned executive' }}</div>
                                <span class="small text-muted">{{ $agent->executive_number ?? 'Number pending' }}</span>
                            </div>
                            <div class="text-end">
                                <span class="badge {{ $agent->is_available ? 'bg-success-transparent text-success' : 'bg-secondary-transparent text-secondary' }}">
                                    {{ $agent->is_available ? 'Available' : 'Offline' }}
                                </span>
                            </div>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No IVR staff executives configured.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-12">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Recent Calls</h5>
                        <a href="{{ route('ecommerce.calling-queue') }}">View calls</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table channel-table align-middle mb-0">
                            <thead><tr><th>Customer</th><th>Agent</th><th>Status</th><th>Duration</th><th>Started</th></tr></thead>
                            <tbody>
                                @forelse ($recentCalls as $call)
                                    @php
                                        $customerName = $call->customer?->name;
                                        $customerPhone = $call->customer?->phone ?: $call->customer_number;
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $customerName ?: ($customerPhone ?: 'Unknown') }}</div>
                                            @if ($customerName && $customerPhone)
                                                <div class="text-muted small">{{ $customerPhone }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $call->assignee?->name ?? 'Unassigned' }}</td>
                                        <td><span class="badge bg-primary-transparent text-primary">{{ str($call->status ?: 'received')->replace('_', ' ')->title() }}</span></td>
                                        <td>{{ number_format((int) $call->duration_seconds) }}s</td>
                                        <td>{{ $call->started_at?->timezone(config('app.timezone'))->format('d M, h:i A') ?? '-' }}</td>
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
