@extends('admin.layouts.app')

@section('page-title', 'Attendance')
@section('page-subtitle', '')

@section('content')
    <style>
        .att-filter-card {
            border-color: #e5ebf3;
            border-radius: 8px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        }

        .att-filter-card .card-body {
            padding: 24px 26px;
        }

        .att-filter-card .form-label {
            color: #0f172a;
            font-weight: 600;
            margin-bottom: 8px;
        }

        .att-card {
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 14px;
            transition: box-shadow 0.2s ease;
        }

        .att-card:hover {
            box-shadow: 0 12px 26px rgba(15, 23, 42, 0.08);
        }

        .att-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 14px;
            flex-shrink: 0;
        }

        .att-punch-panel {
            border-radius: 12px;
            padding: 16px;
            background: #f8fafc;
            border: 1px solid rgba(148, 163, 184, 0.18);
        }

        .att-punch-panel.att-punch-panel--empty {
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-weight: 600;
            font-size: 13px;
            min-height: 120px;
        }

        .att-punch-photo {
            width: 64px;
            height: 64px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid rgba(148, 163, 184, 0.25);
            flex-shrink: 0;
        }

        .att-punch-meta .chip {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #ffffff;
            border: 1px solid rgba(148, 163, 184, 0.22);
            border-radius: 999px;
            padding: 3px 10px;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            margin: 0 6px 6px 0;
        }

        .att-punch-meta .chip a {
            color: inherit;
            text-decoration: none;
        }

        .att-punch-meta .chip a:hover {
            color: #16a34a;
        }
    </style>

    <div class="card mb-3 att-filter-card">
        <div class="card-body">
            <form method="GET" action="{{ route('attendance') }}" class="row g-3 align-items-end">
                @if ($canFilterByUser)
                    <div class="col-md-3">
                        <label class="form-label">Employee</label>
                        <select name="user_id" class="form-select">
                            <option value="">All Employees</option>
                            @foreach ($filterUsers as $filterUser)
                                <option value="{{ $filterUser->id }}" @selected($filters['user_id'] == $filterUser->id)>{{ $filterUser->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-md-3">
                    <label class="form-label">Date From</label>
                    <input type="date" name="date_from" class="form-control" value="{{ $filters['date_from'] }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date To</label>
                    <input type="date" name="date_to" class="form-control" value="{{ $filters['date_to'] }}">
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-success">
                        <i class="ti ti-filter me-1"></i>Apply
                    </button>
                    <a href="{{ route('attendance') }}" class="btn btn-light">
                        <i class="ti ti-refresh me-1"></i>Reset
                    </a>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        @forelse ($records as $record)
            @php
                $recordUser = $record->user;
                $initials = $recordUser?->name
                    ? collect(preg_split('/\s+/', trim($recordUser->name)))->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('')
                    : '?';
                $isComplete = (bool) $record->check_out_time;
            @endphp
            <div class="col-12">
                <div class="card att-card mb-0">
                    <div class="card-body">
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                            <div class="d-flex align-items-center gap-2">
                                <span class="att-avatar">{{ $initials }}</span>
                                <div>
                                    <div class="fw-semibold">{{ $recordUser?->name ?? 'Unknown User' }}</div>
                                    <div class="text-muted small">{{ $record->attendance_date->format('d M Y (D)') }}</div>
                                </div>
                            </div>
                            <span class="badge bg-{{ $isComplete ? 'success' : 'warning text-dark' }}">
                                {{ $isComplete ? 'Day Completed' : 'In Progress' }}
                            </span>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="text-muted small fw-semibold mb-2"><i class="ti ti-login-2 me-1"></i>Check-in</div>
                                @if ($record->check_in_time)
                                    <div class="att-punch-panel d-flex gap-3">
                                        @if ($record->check_in_photo)
                                            <a href="{{ asset('uploads/attendance/'.$record->check_in_photo) }}" target="_blank">
                                                <img src="{{ asset('uploads/attendance/'.$record->check_in_photo) }}" alt="Check-in photo" class="att-punch-photo">
                                            </a>
                                        @endif
                                        <div class="att-punch-meta">
                                            <span class="chip"><i class="ti ti-clock"></i>{{ $record->check_in_time->format('h:i A') }}</span>
                                            @if ($record->check_in_latitude && $record->check_in_longitude)
                                                <span class="chip">
                                                    <a href="https://www.google.com/maps?q={{ $record->check_in_latitude }},{{ $record->check_in_longitude }}" target="_blank">
                                                        <i class="ti ti-map-pin"></i>View location
                                                    </a>
                                                </span>
                                            @endif
                                            @if ($record->check_in_accuracy)
                                                <span class="chip"><i class="ti ti-target-arrow"></i>&plusmn;{{ number_format($record->check_in_accuracy, 0) }}m</span>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <div class="att-punch-panel att-punch-panel--empty">Not checked in</div>
                                @endif
                            </div>
                            <div class="col-md-6">
                                <div class="text-muted small fw-semibold mb-2"><i class="ti ti-logout-2 me-1"></i>Check-out</div>
                                @if ($record->check_out_time)
                                    <div class="att-punch-panel d-flex gap-3">
                                        @if ($record->check_out_photo)
                                            <a href="{{ asset('uploads/attendance/'.$record->check_out_photo) }}" target="_blank">
                                                <img src="{{ asset('uploads/attendance/'.$record->check_out_photo) }}" alt="Check-out photo" class="att-punch-photo">
                                            </a>
                                        @endif
                                        <div class="att-punch-meta">
                                            <span class="chip"><i class="ti ti-clock"></i>{{ $record->check_out_time->format('h:i A') }}</span>
                                            @if ($record->check_out_latitude && $record->check_out_longitude)
                                                <span class="chip">
                                                    <a href="https://www.google.com/maps?q={{ $record->check_out_latitude }},{{ $record->check_out_longitude }}" target="_blank">
                                                        <i class="ti ti-map-pin"></i>View location
                                                    </a>
                                                </span>
                                            @endif
                                            @if ($record->check_out_accuracy)
                                                <span class="chip"><i class="ti ti-target-arrow"></i>&plusmn;{{ number_format($record->check_out_accuracy, 0) }}m</span>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <div class="att-punch-panel att-punch-panel--empty">Not checked out yet</div>
                                @endif
                            </div>
                        </div>

                        @if ($record->breaks->isNotEmpty())
                            <div class="mt-3">
                                <div class="text-muted small fw-semibold mb-2"><i class="ti ti-coffee me-1"></i>Breaks</div>
                                <div class="att-punch-meta">
                                    @foreach ($record->breaks as $break)
                                        <span class="chip">
                                            <i class="ti ti-clock"></i>{{ $break->start_time->format('h:i A') }}
                                            &ndash;
                                            {{ $break->end_time?->format('h:i A') ?? 'Ongoing' }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="card-body text-center text-muted py-5">No attendance records found.</div>
                </div>
            </div>
        @endforelse
    </div>

    <div class="mt-3">
        {{ $records->links() }}
    </div>
@endsection
