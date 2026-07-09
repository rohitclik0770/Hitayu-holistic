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
    <div class="row">
        <x-admin.stat-card label="Total Tickets" :value="$stats['total']" icon="ti ti-lifebuoy" color="primary" />
        <x-admin.stat-card label="Open" :value="$stats['open']" icon="ti ti-sparkles" color="info" />
        <x-admin.stat-card label="In Progress" :value="$stats['in_progress']" icon="ti ti-user-check" color="success" />
        <x-admin.stat-card label="On Hold" :value="$stats['on_hold']" icon="ti ti-player-pause" color="warning" />
        <x-admin.stat-card label="Today Follow-ups" :value="$stats['today_followups']" icon="ti ti-calendar-time" color="warning" />
        <x-admin.stat-card label="Overdue" :value="$stats['overdue_followups']" icon="ti ti-alert-triangle" color="danger" />
        <x-admin.stat-card label="Resolved" :value="$stats['resolved']" icon="ti ti-circle-check" color="success" />
        <x-admin.stat-card label="Closed" :value="$stats['closed']" icon="ti ti-circle-x" color="danger" />
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 mb-3">
                @foreach ([
                    'all' => 'All Tickets',
                    'open' => 'Open',
                    'in-progress' => 'In Progress',
                    'on-hold' => 'On Hold',
                    'follow-ups' => 'Follow-ups',
                    'ivr' => 'IVR Tickets',
                    'resolved' => 'Resolved',
                    'closed' => 'Closed',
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
                        @forelse ($tickets as $ticket)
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
                        @empty
                            <tr>
                                <td colspan="11" class="text-center text-muted py-4">No support tickets available.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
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
