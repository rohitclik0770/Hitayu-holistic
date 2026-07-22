@extends('admin.layouts.app')

@section('page-title', 'Support')
@section('page-subtitle', '')

@section('page-actions')
    @if (user_can('support.staff.manage'))
    <a href="{{ route('support.staff.index') }}" class="btn btn-light me-2">
        <i class="ti ti-headset me-1"></i>Support Staff
    </a>
    @endif
    @if (user_can('support.create'))
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createTicketModal">
        <i class="ti ti-circle-plus me-1"></i>New Ticket
    </button>
    @endif
@endsection

@section('content')
    @include('admin.partials.channel-dashboard-styles')

    <style>
        .support-quicklink {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 0;
            border-bottom: 1px solid rgba(15, 23, 42, .08);
            color: #0f172a;
        }

        .support-quicklink:last-child {
            border-bottom: 0;
        }

        .support-quicklink:hover {
            color: var(--bs-primary);
        }

        .support-filter-card {
            border-color: #e5ebf3;
            border-radius: 8px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .support-filter-card .card-body {
            padding: 24px 26px;
        }

        .support-filter-form {
            display: grid;
            grid-template-columns: minmax(180px, 0.7fr) minmax(180px, 0.7fr) minmax(180px, 0.7fr) minmax(145px, 0.55fr) minmax(145px, 0.55fr) max-content;
            gap: 12px;
            align-items: end;
        }

        .support-filter-field {
            min-width: 0;
        }

        .support-filter-field--search {
            grid-column: 1 / -1;
            margin-bottom: 4px;
        }

        .support-search-box {
            position: relative;
            display: flex;
            align-items: center;
        }

        .support-search-box .support-search-icon {
            position: absolute;
            left: 14px;
            font-size: 17px;
            color: #94a3b8;
            pointer-events: none;
        }

        .support-search-input {
            min-height: 46px;
            padding-left: 40px;
            border-color: #e2e8f0;
            border-radius: 8px;
        }

        .support-search-input:focus {
            border-color: #16a34a;
            box-shadow: 0 0 0 .2rem rgba(22, 163, 74, .12);
        }

        .support-filter-card .form-label {
            color: #0f172a;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .support-filter-card .form-select,
        .support-filter-card .form-control {
            min-height: 46px;
        }

        .support-filter-toggle {
            min-height: 40px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 6px;
            font-weight: 700;
        }

        .support-filter-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 8px;
            flex-wrap: nowrap;
        }

        .support-filter-btn {
            min-height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            border-radius: 6px;
            font-weight: 700;
            padding: 0 14px;
            white-space: nowrap;
        }

        .support-segment-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 14px;
        }

        .support-segment-tabs .btn {
            border-radius: 999px;
            font-weight: 700;
        }

        .support-ticket-card {
            border: 2px solid #e5ebf3;
            border-radius: 8px;
            box-shadow: 0 8px 22px rgba(15, 23, 42, .05);
            transition: box-shadow .2s ease, transform .2s ease;
        }

        .support-ticket-card:hover {
            box-shadow: 0 14px 30px rgba(15, 23, 42, .08);
            transform: translateY(-1px);
        }

        .support-ticket-card.is-status-open {
            border-color: #2563eb;
            background: linear-gradient(90deg, rgba(37, 99, 235, .06), #ffffff 15%);
        }

        .support-ticket-card.is-status-in-progress {
            border-color: #16a34a;
            background: linear-gradient(90deg, rgba(22, 163, 74, .07), #ffffff 15%);
        }

        .support-ticket-card.is-status-on-hold {
            border-color: #f59e0b;
            background: linear-gradient(90deg, rgba(245, 158, 11, .07), #ffffff 15%);
        }

        .support-ticket-card.is-status-resolved {
            border-color: #059669;
            background: linear-gradient(90deg, rgba(5, 150, 105, .07), #ffffff 15%);
        }

        .support-ticket-card.is-status-closed {
            border-color: #64748b;
            background: linear-gradient(90deg, rgba(100, 116, 139, .08), #ffffff 15%);
        }

        .support-ticket-card.is-overdue {
            border-color: #f59e0b;
            background: linear-gradient(90deg, rgba(245, 158, 11, .07), #ffffff 15%);
        }

        .support-ticket-card.is-ongoing {
            border: 2px solid #f59e0b;
            background: linear-gradient(90deg, rgba(245, 158, 11, .09), #ffffff 16%);
            box-shadow: 0 0 0 3px rgba(245, 158, 11, .12), 0 14px 30px rgba(15, 23, 42, .08);
        }

        .support-ticket-card.is-urgent {
            border-color: #ef4444;
        }

        .support-ongoing-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            color: #92400e;
            background: #fef3c7;
            border: 1px solid #fcd34d;
        }

        .support-ongoing-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #f59e0b;
            box-shadow: 0 0 0 rgba(245, 158, 11, .5);
            animation: support-ongoing-pulse 1.5s infinite;
        }

        @keyframes support-ongoing-pulse {
            70% { box-shadow: 0 0 0 6px rgba(245, 158, 11, 0); }
            100% { box-shadow: 0 0 0 0 rgba(245, 158, 11, 0); }
        }

        .support-ticket-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 15px;
            flex-shrink: 0;
            box-shadow: 0 8px 18px rgba(16, 185, 129, .24);
        }

        .support-ticket-chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            border: 1px solid rgba(148, 163, 184, .22);
            border-radius: 999px;
            padding: 4px 10px;
            color: #334155;
            background: #f8fafc;
            font-size: 12px;
            font-weight: 700;
            line-height: 1.4;
        }

        .support-ticket-panel {
            height: 100%;
            padding: 16px 18px;
            border: 1px solid rgba(148, 163, 184, .16);
            border-radius: 8px;
            background: #ffffff;
        }

        .support-ticket-panel__title {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            color: #0f172a;
            font-weight: 800;
        }

        .support-ticket-panel__icon {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-size: 18px;
        }

        .support-ticket-panel__body {
            color: #64748b;
            font-size: 13px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        @media (max-width: 1199.98px) {
            .support-filter-form {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .support-filter-actions {
                grid-column: 1 / -1;
                justify-content: flex-start;
            }
        }

        @media (max-width: 767.98px) {
            .support-filter-form {
                grid-template-columns: 1fr;
            }

            .support-filter-actions {
                grid-column: auto;
                flex-wrap: wrap;
            }
        }
    </style>

    @if ($showDashboard ?? false)
    <div class="row g-4 mb-4">
        <div class="col-xl-5">
            <div class="card channel-hero h-100" style="--channel-start:#9dc83e;--channel-end:#1f7148">
                <div class="card-body d-flex align-items-center gap-4">
                    <div class="channel-hero-icon"><i class="ti ti-lifebuoy"></i></div>
                    <div>
                        <p class="mb-1 opacity-75">Today's Ticket Activity</p>
                        <h2 class="text-white mb-2">{{ number_format($stats['today_created']) }} new tickets</h2>
                        <span>{{ number_format($stats['open']) }} open · {{ number_format($stats['resolved']) }} resolved</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-7">
            <div class="row g-3">
                @foreach ([
                    ['Open', 'open', 'ti ti-sparkles'],
                    ['In Progress', 'in_progress', 'ti ti-user-check'],
                    ['On Hold', 'on_hold', 'ti ti-player-pause'],
                    ['Overdue Follow-ups', 'overdue_followups', 'ti ti-alert-triangle'],
                ] as [$label, $key, $icon])
                    <div class="col-6 col-lg-3">
                        <div class="card channel-stat h-100">
                            <div class="card-body">
                                <div class="channel-stat-icon"><i class="{{ $icon }}"></i></div>
                                <h3>{{ number_format($stats[$key]) }}</h3>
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
            ['Today Follow-ups', 'today_followups', 'ti ti-calendar-time', 'warning'],
            ['Resolved', 'resolved', 'ti ti-circle-check', 'success'],
            ['Closed', 'closed', 'ti ti-circle-x', 'secondary'],
            ['IVR Sourced', 'ivr_sourced', 'ti ti-headset', 'info'],
        ] as [$label, $key, $icon, $color])
            <div class="col-6 col-xl-3">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body d-flex align-items-center gap-3">
                        <span class="avatar avatar-lg rounded-3 bg-{{ $color }} bg-opacity-10 text-{{ $color }}">
                            <i class="{{ $icon }} fs-3"></i>
                        </span>
                        <div>
                            <h3 class="mt-0 mb-1">{{ number_format($stats[$key]) }}</h3>
                            <span class="text-muted">{{ $label }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-4 mb-4">
        <div class="col-xl-7">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                        <h5 class="mb-0">Support Staff Workload</h5>
                        @if (user_can('support.staff.manage'))
                            <a href="{{ route('support.staff.index') }}" class="badge bg-primary-transparent text-primary text-decoration-none">Manage staff</a>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table channel-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Staff</th>
                                    <th class="text-end">Open</th>
                                    <th class="text-end">Resolved</th>
                                    <th class="text-end">Availability</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($staffWorkload as $row)
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="avatar avatar-sm rounded-circle bg-light text-primary">
                                                    <i class="ti ti-user"></i>
                                                </span>
                                                <div>
                                                    <div class="fw-semibold">{{ $row['profile']->user?->name ?? 'Unassigned' }}</div>
                                                    <div class="text-muted small">{{ $row['profile']->department ?: 'General' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="text-end">{{ number_format($row['open_count']) }}</td>
                                        <td class="text-end text-success fw-semibold">{{ number_format($row['resolved_count']) }}</td>
                                        <td class="text-end">
                                            <span class="badge {{ $row['profile']->is_available ? 'bg-success-transparent text-success' : 'bg-secondary-transparent text-secondary' }}">
                                                {{ $row['profile']->is_available ? 'Available' : 'Offline' }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">No support staff configured.</td>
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
                    <h5 class="mb-3">Jump to a Queue</h5>
                    @foreach ([
                        'open' => ['Open Tickets', 'open', 'ti ti-sparkles'],
                        'in-progress' => ['In Progress', 'in_progress', 'ti ti-user-check'],
                        'on-hold' => ['On Hold', 'on_hold', 'ti ti-player-pause'],
                        'follow-ups' => ['Today Follow-ups', 'today_followups', 'ti ti-calendar-time'],
                        'resolved' => ['Resolved', 'resolved', 'ti ti-circle-check'],
                        'closed' => ['Closed', 'closed', 'ti ti-circle-x'],
                    ] as $segmentKey => [$label, $statKey, $icon])
                        <a href="{{ route('support.segment', $segmentKey) }}" class="support-quicklink text-decoration-none">
                            <span><i class="{{ $icon }} me-2"></i>{{ $label }}</span>
                            <span class="badge bg-light text-dark border">{{ number_format($stats[$statKey]) }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-xl-12">
            <div class="card channel-panel h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">Recent Tickets</h5>
                        <a href="{{ route('support.segment', 'all') }}">View all</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table channel-table align-middle mb-0">
                            <thead><tr><th>Ticket</th><th>Customer</th><th>Assigned Staff</th><th>Status</th><th>Created</th></tr></thead>
                            <tbody>
                                @forelse ($recentTickets as $recentTicket)
                                    <tr>
                                        <td><a href="{{ route('support.show', $recentTicket) }}" class="fw-semibold text-decoration-none">{{ $recentTicket->ticket_number }}</a></td>
                                        <td>{{ $recentTicket->customer_name ?: $recentTicket->customer?->name ?: 'Guest' }}</td>
                                        <td>{{ $recentTicket->assignee?->name ?? 'Unassigned' }}</td>
                                        <td><span class="badge bg-primary-transparent text-primary">{{ str($recentTicket->status)->replace('_', ' ')->title() }}</span></td>
                                        <td>{{ $recentTicket->created_at->format('d M, h:i A') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">No support tickets yet.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    @if (! ($showDashboard ?? false))
    @php
        $hasActiveFilters = collect($filters)->filter(fn ($value) => filled($value))->isNotEmpty();
    @endphp
    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
        <div>
            <h5 class="mb-1">{{ $segment === 'all' ? 'All Tickets' : str($segment)->replace('-', ' ')->title() }}</h5>
            <div class="text-muted small">{{ number_format($tickets->count()) }} ticket{{ $tickets->count() === 1 ? '' : 's' }} in this view</div>
        </div>
        <button
            type="button"
            class="btn btn-success support-filter-toggle"
            data-bs-toggle="collapse"
            data-bs-target="#supportFilterPanel"
            aria-expanded="{{ $hasActiveFilters ? 'true' : 'false' }}"
            aria-controls="supportFilterPanel"
        >
            <i class="ti ti-filter me-1"></i>Filter
        </button>
    </div>

    <div class="collapse {{ $hasActiveFilters ? 'show' : '' }}" id="supportFilterPanel">
        <div class="card mb-3 support-filter-card">
            <div class="card-body">
                <div class="support-segment-tabs">
                    @foreach ([
                        'all' => 'All Tickets',
                        'ivr' => 'IVR Tickets',
                        'open' => 'Open',
                        'in-progress' => 'In Progress',
                        'on-hold' => 'On Hold',
                        'follow-ups' => 'Follow-ups',
                        'resolved' => 'Resolved',
                        'closed' => 'Closed',
                    ] as $key => $label)
                        <a href="{{ route('support.segment', $key) }}" class="btn btn-sm {{ $segment === $key ? 'btn-primary' : 'btn-light' }}">{{ $label }}</a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('support.segment', $segment) }}" class="support-filter-form">
                    <div class="support-filter-field support-filter-field--search">
                        <label class="form-label">Search</label>
                        <div class="support-search-box">
                            <i class="ti ti-search support-search-icon"></i>
                            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control support-search-input" placeholder="Search by customer name, phone, ticket ref or call ref...">
                        </div>
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Source</label>
                        <select name="source" class="form-select">
                            <option value="">All</option>
                            @foreach ($sources as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['source'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All</option>
                            @foreach ($statuses as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select">
                            <option value="">All</option>
                            @foreach ($priorities as $key => $label)
                                <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Assigned Staff</label>
                        <select name="assigned_to" class="form-select">
                            <option value="">All</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}" @selected(($filters['assigned_to'] ?? '') == $user->id)>{{ $user->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Date From</label>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control">
                    </div>
                    <div class="support-filter-field">
                        <label class="form-label">Date To</label>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control">
                    </div>
                    <div class="support-filter-actions">
                        <button class="btn btn-success support-filter-btn" type="submit"><i class="ti ti-filter"></i>Apply</button>
                        <a href="{{ route('support.segment', $segment) }}" class="btn btn-light support-filter-btn"><i class="ti ti-refresh"></i>Reset</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @forelse ($tickets as $ticket)
            @php
                $customerName = $ticket->customer_name ?: $ticket->customer?->name ?: 'Support Customer';
                $initials = str($customerName)->explode(' ')->filter()->take(2)->map(fn ($part) => str($part)->substr(0, 1)->upper())->implode('');
                $initials = $initials !== '' ? $initials : 'SC';
                $statusLabel = $statuses[$ticket->status] ?? str($ticket->status)->replace('_', ' ')->title()->toString();
                $statusColor = match ($ticket->status) {
                    'open' => 'primary',
                    'in_progress' => 'success',
                    'on_hold' => 'warning text-dark',
                    'resolved' => 'success',
                    'closed' => 'secondary',
                    default => 'primary',
                };
                $priorityColor = match ($ticket->priority) {
                    'urgent' => 'danger',
                    'high' => 'warning text-dark',
                    'low' => 'secondary',
                    default => 'info',
                };
                $sourceLabel = $sources[$ticket->source] ?? str($ticket->source)->title()->toString();
                $categoryLabel = $categories[$ticket->category] ?? str($ticket->category)->replace('_', ' ')->title()->toString();
                $priorityLabel = $priorities[$ticket->priority] ?? str($ticket->priority)->title()->toString();
                $overdue = $ticket->followup_at && $ticket->followup_at->isPast() && ! in_array($ticket->status, ['resolved', 'closed'], true);
                $ticketTime = $ticket->created_at?->timezone(config('app.timezone'));
                $ivrCall = $ticket->ivrCall;
                $order = $ticket->order;
                $callStatus = is_string($ivrCall?->status) ? strtolower($ivrCall->status) : null;
                $isOngoingCall = $ivrCall && in_array($callStatus, \App\Models\IvrCall::answeredStatuses(), true) && ! $ivrCall->ended_at;
                $statusClass = 'is-status-'.str($ticket->status ?: 'open')->replace('_', '-')->slug('-');
                $recordingUrl = $ivrCall?->recording_file;
            @endphp
            <div class="col-12">
                <div class="card support-ticket-card {{ $statusClass }} {{ $isOngoingCall ? 'is-ongoing' : '' }} {{ $overdue ? 'is-overdue' : '' }} {{ $ticket->priority === 'urgent' ? 'is-urgent' : '' }}">
                    <div class="card-body">
                        <div class="d-flex align-items-start justify-content-between gap-3 flex-wrap mb-3">
                            <div class="d-flex align-items-start gap-3 flex-wrap">
                                <div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        @if ($isOngoingCall)
                                            <span class="badge support-ongoing-badge"><span class="support-ongoing-dot"></span>Ongoing</span>
                                        @endif
                                        <span class="badge bg-{{ $statusColor }}">{{ $statusLabel }}</span>
                                        <span class="badge bg-{{ $priorityColor }}">{{ $priorityLabel }}</span>
                                        @if ($overdue)
                                            <span class="badge bg-danger"><i class="ti ti-alert-triangle me-1"></i>Overdue</span>
                                        @endif
                                    </div>
                                    <div class="fw-semibold text-muted">{{ $ticketTime?->format('d M Y, h:i A') ?: '-' }}</div>
                                    <div class="mt-2">
                                        <div class="fw-bold">{{ $ticket->ticket_number }}</div>
                                        <div class="text-muted">Ref: {{ $ticket->source_reference ?: '-' }}</div>
                                    </div>
                                </div>
                                <div class="support-ticket-avatar">{{ $initials }}</div>
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                                        <h5 class="mb-0">{{ $customerName }}</h5>
                                        <span class="badge bg-light text-dark border">{{ $sourceLabel }}</span>
                                    </div>
                                    <div class="text-muted">{{ $ticket->email ?: 'Email not available' }}</div>
                                    <a href="tel:{{ $ticket->phone }}" class="text-decoration-none text-dark d-inline-flex align-items-center gap-1 mt-1">
                                        <i class="ti ti-phone"></i>{{ $ticket->phone ?: '-' }}
                                    </a>
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        <span class="support-ticket-chip"><i class="ti ti-tag"></i>{{ $categoryLabel }}</span>
                                        @if ($order)
                                            <span class="support-ticket-chip"><i class="ti ti-shopping-cart"></i>{{ $order->order_number }}</span>
                                        @endif
                                        @if ($ticket->followup_at)
                                            <span class="support-ticket-chip"><i class="ti ti-calendar-time"></i>{{ $ticket->followup_at->format('d M, h:i A') }}</span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="text-muted small">Assigned Staff</div>
                                <div class="fw-semibold mb-2">{{ $ticket->assignee?->name ?? 'Unassigned' }}</div>
                                <a href="{{ route('support.show', $ticket) }}" class="btn btn-sm btn-success">
                                    <i class="ti ti-edit me-1"></i>Open Ticket
                                </a>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-xl-4 col-md-6">
                                <div class="support-ticket-panel">
                                    <div class="support-ticket-panel__title">
                                        <span class="support-ticket-panel__icon bg-primary bg-opacity-10 text-primary"><i class="ti ti-user"></i></span>
                                        Customer Profile
                                    </div>
                                    <div class="support-ticket-panel__body">
                                        <div>{{ $customerName }}</div>
                                        <div>{{ $ticket->phone ?: 'Phone not available' }}</div>
                                        <div>{{ $ticket->email ?: 'Email not available' }}</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-xl-4 col-md-6">
                                <div class="support-ticket-panel">
                                    <div class="support-ticket-panel__title">
                                        <span class="support-ticket-panel__icon bg-success bg-opacity-10 text-success"><i class="ti ti-headset"></i></span>
                                        Support Context
                                    </div>
                                    <div class="support-ticket-panel__body">
                                        <div>Subject: {{ $ticket->subject ?: '-' }}</div>
                                        <div>Source: {{ $sourceLabel }}</div>
                                        <div>Call Status: {{ $ivrCall?->status ? str($ivrCall->status)->replace('-', ' ')->title() : '-' }}</div>
                                        @if ($ivrCall)
                                            <div class="mt-2">
                                                @if ($recordingUrl)
                                                    <a href="{{ $recordingUrl }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                        <i class="ti ti-player-play me-1"></i>Recording
                                                    </a>
                                                @else
                                                    <span class="text-muted small">
                                                        <i class="ti ti-player-pause me-1"></i>Recording not received
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="col-xl-4 col-md-12">
                                <div class="support-ticket-panel">
                                    <div class="support-ticket-panel__title">
                                        <span class="support-ticket-panel__icon bg-warning bg-opacity-10 text-warning"><i class="ti ti-notes"></i></span>
                                        Latest Remark
                                    </div>
                                    <div class="support-ticket-panel__body">
                                        {{ $ticket->last_remark ?: $ticket->description ?: 'No remarks recorded.' }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card support-ticket-card">
                    <div class="card-body text-center text-muted py-5">
                        <i class="ti ti-inbox fs-1 d-block mb-2"></i>
                        No support tickets found.
                    </div>
                </div>
            </div>
        @endforelse
    </div>
    @endif
@endsection

@section('modals')
    @if (user_can('support.create'))
    <div class="modal fade" id="createTicketModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content" method="POST" action="{{ route('support.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">New Support Ticket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer Name</label>
                            <input type="text" name="customer_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Subject</label>
                            <input type="text" name="subject" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Category</label>
                            <select name="category" class="form-select" required>
                                @foreach ($categories as $key => $label)
                                    <option value="{{ $key }}" @selected($key === 'general')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-select" required>
                                @foreach ($priorities as $key => $label)
                                    <option value="{{ $key }}" @selected($key === 'medium')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Follow-up</label>
                            <input type="datetime-local" name="followup_at" class="form-control">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="last_remark" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Ticket</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endsection
