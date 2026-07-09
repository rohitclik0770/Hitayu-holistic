@extends('admin.layouts.app')

@section('page-title', 'Support Staff')
@section('page-subtitle', 'Manage support staff and their IVR numbers')

@section('page-actions')
    <a href="{{ route('support.index') }}" class="btn btn-light me-2">Back to Tickets</a>
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addStaffModal">
        <i class="ti ti-circle-plus me-1"></i>Add Support Staff
    </button>
@endsection

@section('content')
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead class="thead-light">
                        <tr>
                            <th>Staff</th>
                            <th>Email</th>
                            <th>IVR Number</th>
                            <th>Department</th>
                            <th>Availability</th>
                            <th>Priority</th>
                            <th>Max Open Tickets</th>
                            <th class="text-end no-sort">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($staff as $profile)
                            <tr>
                                <td class="fw-semibold">{{ $profile->user?->name ?? '-' }}</td>
                                <td>{{ $profile->user?->email ?? '-' }}</td>
                                <td>{{ $profile->ivr_number ?: '-' }}</td>
                                <td>{{ $profile->department ?: '-' }}</td>
                                <td>
                                    <span class="badge {{ $profile->is_available ? 'bg-success' : 'bg-secondary' }}">
                                        {{ $profile->is_available ? 'Available' : 'Unavailable' }}
                                    </span>
                                </td>
                                <td>{{ $profile->priority }}</td>
                                <td>{{ $profile->max_open_tickets }}</td>
                                <td class="text-end">
                                    <form method="POST" action="{{ route('support.staff.action', $profile) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="action" value="toggle_availability">
                                        <button type="submit" class="btn btn-sm btn-outline-primary">
                                            {{ $profile->is_available ? 'Mark Unavailable' : 'Mark Available' }}
                                        </button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editStaffModal{{ $profile->id }}">Edit</button>
                                    <form method="POST" action="{{ route('support.staff.action', $profile) }}" class="d-inline" onsubmit="return confirm('Remove this support staff member?');">
                                        @csrf
                                        <input type="hidden" name="action" value="remove">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Remove</button>
                                    </form>
                                </td>
                            </tr>

                            <div class="modal fade" id="editStaffModal{{ $profile->id }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog modal-dialog-centered">
                                    <form class="modal-content" method="POST" action="{{ route('support.staff.action', $profile) }}">
                                        @csrf
                                        <input type="hidden" name="action" value="update">
                                        <div class="modal-header">
                                            <h5 class="modal-title">Edit {{ $profile->user?->name }}</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label class="form-label">IVR Number</label>
                                                <input type="text" name="ivr_number" class="form-control" value="{{ $profile->ivr_number }}">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Department</label>
                                                <input type="text" name="department" class="form-control" value="{{ $profile->department }}">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Priority</label>
                                                <input type="number" name="priority" class="form-control" value="{{ $profile->priority }}" min="1" max="1000">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Max Open Tickets</label>
                                                <input type="number" name="max_open_tickets" class="form-control" value="{{ $profile->max_open_tickets }}" min="1" max="1000">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Remarks</label>
                                                <textarea name="remarks" class="form-control" rows="2">{{ $profile->remarks }}</textarea>
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary">Save Changes</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No support staff added yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <div class="modal fade" id="addStaffModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('support.staff.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add Support Staff</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">User</label>
                        <select name="user_id" class="form-select" required>
                            <option value="">Select user</option>
                            @foreach ($availableUsers as $user)
                                <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">IVR Number</label>
                        <input type="text" name="ivr_number" class="form-control" placeholder="Executive number reported by IVR webhook">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Department</label>
                        <input type="text" name="department" class="form-control">
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Priority</label>
                            <input type="number" name="priority" class="form-control" value="100" min="1" max="1000">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Max Open Tickets</label>
                            <input type="number" name="max_open_tickets" class="form-control" value="10" min="1" max="1000">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Staff</button>
                </div>
            </form>
        </div>
    </div>
@endsection
