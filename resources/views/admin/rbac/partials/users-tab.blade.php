<style>
    .um-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 13px;
        flex-shrink: 0;
        box-shadow: 0 2px 6px rgba(22, 163, 74, .25);
    }
</style>

<div class="um-section-header">
    <h6><i class="ti ti-users me-2 text-success"></i>Users</h6>
    <div class="input-group input-group-sm" style="max-width: 320px;">
        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
        <input type="text" class="form-control" id="userDirectorySearch" placeholder="Search name or email...">
    </div>
</div>

<div class="table-responsive">
    <table class="table table-hover align-middle mb-0" id="userDirectoryTable">
        <thead class="thead-light">
            <tr>
                <th>User</th>
                <th>Phone</th>
                <th>Manager</th>
                <th>Roles</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($users as $user)
                @php
                    $initials = collect(preg_split('/\s+/', trim($user->name)))->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('') ?: '?';
                    $overridesPayload = $user->permissionOverrides->mapWithKeys(fn ($override) => [$override->permission_id => $override->allowed ? 'allow' : 'deny']);
                @endphp
                <tr class="user-directory-row" data-search="{{ mb_strtolower($user->name.' '.$user->email) }}">
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <span class="um-avatar">{{ $initials }}</span>
                            <div>
                                <div class="fw-semibold">{{ $user->name }}</div>
                                <small class="text-muted">{{ $user->email }}</small>
                            </div>
                        </div>
                    </td>
                    <td>{{ $user->phone ?: '—' }}</td>
                    <td>
                        @if ($user->reportingManager)
                            <span class="fw-semibold">{{ $user->reportingManager->name }}</span>
                            <small class="d-block text-muted">{{ $user->reportingManager->email }}</small>
                        @else
                            <span class="text-muted">No manager</span>
                        @endif
                    </td>
                    <td>
                        @forelse ($user->roles as $role)
                            <span class="badge bg-primary-transparent text-primary">{{ $role->label }}</span>
                        @empty
                            <span class="text-muted">No role</span>
                        @endforelse
                    </td>
                    <td>
                        <span class="badge {{ $user->is_active ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger' }}">
                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    <td class="text-end">
                        <div class="d-inline-flex align-items-center gap-2">
                            @if (user_can('users.edit') || user_can('users.permissions'))
                                <button type="button" class="btn btn-sm btn-primary"
                                    data-bs-toggle="offcanvas" data-bs-target="#userEditOffcanvas"
                                    data-user="{{ json_encode($user->only(['id', 'name', 'email', 'phone', 'is_active', 'reporting_manager_id'])) }}"
                                    data-user-roles="{{ json_encode($user->roles->pluck('id')) }}"
                                    data-user-overrides="{{ json_encode($overridesPayload) }}">
                                    <i class="ti ti-pencil me-1"></i>Manage
                                </button>
                            @endif
                            @if (user_can('users.deactivate') || user_can('users.delete'))
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="ti ti-dots"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        @if (user_can('users.deactivate'))
                                            <li>
                                                <form method="POST" action="{{ route('erp.rbac.users.toggle-active', $user) }}">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">
                                                    <button type="submit" class="dropdown-item">
                                                        <i class="ti ti-{{ $user->is_active ? 'ban' : 'check' }} me-2"></i>{{ $user->is_active ? 'Deactivate user' : 'Activate user' }}
                                                    </button>
                                                </form>
                                            </li>
                                        @endif
                                        @if (user_can('users.delete'))
                                            <li>
                                                <form method="POST" action="{{ route('erp.rbac.users.destroy', $user) }}" onsubmit="return confirm('Remove {{ $user->name }}? This can be restored later.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="dropdown-item text-danger">
                                                        <i class="ti ti-trash me-2"></i>Remove user
                                                    </button>
                                                </form>
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">No users found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($trashedUsers->isNotEmpty())
    <div class="border-top p-3">
        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#trashedUsersPanel">
            <i class="ti ti-trash me-1"></i>Removed Users ({{ $trashedUsers->count() }})
        </button>
        <div class="collapse mt-2" id="trashedUsersPanel">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="thead-light">
                        <tr>
                            <th>User</th>
                            <th>Removed</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($trashedUsers as $user)
                            <tr>
                                <td>
                                    <span class="fw-semibold">{{ $user->name }}</span>
                                    <small class="d-block text-muted">{{ $user->email }}</small>
                                </td>
                                <td>{{ $user->deleted_at?->format('d M Y H:i') }}</td>
                                <td class="text-end">
                                    @if (user_can('users.delete'))
                                        <form method="POST" action="{{ route('erp.rbac.users.restore', $user->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-success">Restore</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

<script>
    document.getElementById('userDirectorySearch')?.addEventListener('input', function (event) {
        const term = event.target.value.trim().toLowerCase();
        document.querySelectorAll('.user-directory-row').forEach(function (row) {
            row.classList.toggle('d-none', term !== '' && !row.dataset.search.includes(term));
        });
    });
</script>
