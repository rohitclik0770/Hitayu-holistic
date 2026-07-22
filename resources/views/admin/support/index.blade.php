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
    </style>

    @if ($segment === 'all')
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
    @else

    <h5 class="mb-3">All Tickets</h5>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ([
                    'ivr' => 'IVR Tickets',
                    'open' => 'Open',
                    'in-progress' => 'In Progress',
                    'on-hold' => 'On Hold',
                    'follow-ups' => 'Follow-ups',
                    'resolved' => 'Resolved',
                    'closed' => 'Closed',
                    'all' => 'All Tickets',
                ] as $key => $label)
                    <a href="{{ route('support.segment', $key) }}" class="btn btn-sm {{ $segment === $key ? 'btn-primary' : 'btn-light' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('support.segment', $segment) }}" class="row g-2 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Search</label>
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Ticket, name, phone, subject">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Source</label>
                    <select name="source" class="form-select">
                        <option value="">All</option>
                        @foreach ($sources as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['source'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All</option>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">Priority</label>
                    <select name="priority" class="form-select">
                        <option value="">All</option>
                        @foreach ($priorities as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['priority'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">Assigned Staff</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">All</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected(($filters['assigned_to'] ?? '') == $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">From</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-2 col-md-6">
                    <label class="form-label">To</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control">
                </div>
                <div class="col-lg-4 col-md-12 d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><i class="ti ti-filter me-1"></i>Apply</button>
                    <a href="{{ route('support.segment', $segment) }}" class="btn btn-light"><i class="ti ti-refresh me-1"></i>Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table datatable align-middle" data-dt-order-column="9" data-dt-order-direction="desc">
                    <thead class="thead-light">
                        <tr>
                            <th>Ticket</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Source</th>
                            <th>Assigned Staff</th>
                            <th>Category</th>
                            <th>Priority</th>
                            <th>Status</th>
                            <th>Last Remark</th>
                            <th>Created</th>
                            <th class="text-end no-sort">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            @php
                                $overdue = $ticket->followup_at && $ticket->followup_at->isPast() && ! in_array($ticket->status, ['resolved', 'closed'], true);
                            @endphp
                            <tr class="{{ $overdue ? 'table-warning' : '' }}">
                                <td class="fw-semibold">{{ $ticket->ticket_number }}</td>
                                <td>{{ $ticket->customer_name ?: $ticket->customer?->name ?: 'Guest' }}</td>
                                <td>{{ $ticket->phone ?: '-' }}</td>
                                <td>{{ $sources[$ticket->source] ?? str($ticket->source)->title() }}</td>
                                <td>{{ $ticket->assignee?->name ?? '-' }}</td>
                                <td>{{ $categories[$ticket->category] ?? str($ticket->category)->title() }}</td>
                                <td><span class="badge bg-light text-dark border">{{ $priorities[$ticket->priority] ?? str($ticket->priority)->title() }}</span></td>
                                <td><span class="badge bg-primary-transparent text-primary">{{ $statuses[$ticket->status] ?? str($ticket->status)->replace('_', ' ')->title() }}</span></td>
                                <td style="min-width: 180px;">{{ $ticket->last_remark ?: '-' }}</td>
                                <td>{{ $ticket->created_at->format('d M Y') }}</td>
                                <td class="text-end">
                                    <a href="{{ route('support.show', $ticket) }}" class="btn btn-sm btn-outline-primary">Open</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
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
