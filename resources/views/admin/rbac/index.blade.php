@extends('admin.layouts.app')

@section('page-title', 'Roles & Permissions')
@section('page-subtitle', 'Dynamic RBAC control for roles, users, permissions and overrides.')

@section('page-actions')
    @if (user_can('users.create'))
        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#createUserModal">
            <i class="ti ti-user-plus me-1"></i>Create User
        </button>
    @endif
    @if (user_can('roles.create'))
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRoleModal">
            <i class="ti ti-user-shield me-1"></i>Create Role
        </button>
    @endif
    @if (user_can('permissions.create'))
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#createPermissionModal">
            <i class="ti ti-key me-1"></i>Create Permission
        </button>
    @endif
@endsection

@section('content')
    @php
        $canEditRoles = user_can('roles.edit');
        $canAssignRolePermissions = user_can('permissions.assign');
        $canManageUserAccess = user_can('users.permissions');
    @endphp
    <div class="row">
        <x-admin.stat-card label="Roles" :value="$roles->count()" icon="ti ti-user-shield" color="primary" />
        <x-admin.stat-card label="Permissions" :value="$permissions->count()" icon="ti ti-key" color="info" />
        <x-admin.stat-card label="Users" :value="$users->count()" icon="ti ti-users" color="success" />
        <x-admin.stat-card label="Modules" :value="$groupedPermissions->count()" icon="ti ti-layout-grid" color="warning" />
    </div>

    <div class="row">
        <div class="col-xl-5">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Roles</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Role</th>
                                    <th>Permissions</th>
                                    <th>Users</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($roles as $role)
                                    <tr>
                                        <td>
                                            <strong>{{ $role->label }}</strong>
                                            <small class="d-block text-muted">{{ $role->name }}</small>
                                        </td>
                                        <td>{{ $role->permissions_count }}</td>
                                        <td>{{ $role->users_count }}</td>
                                        <td>
                                            <span class="badge {{ $role->is_active ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger' }}">
                                                {{ $role->is_active ? 'Active' : 'Inactive' }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Users</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>User</th>
                                    <th>Manager</th>
                                    <th>Roles</th>
                                    @if ($canManageUserAccess)
                                        <th class="text-end">Control</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($users as $user)
                                    <tr>
                                        <td>
                                            <strong>{{ $user->name }}</strong>
                                            <small class="d-block text-muted">{{ $user->email }}</small>
                                        </td>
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
                                        @if ($canManageUserAccess)
                                            <td class="text-end">
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#userAccessModal{{ $user->id }}">
                                                    Manage
                                                </button>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-7">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Role Permission Matrix</h5>
                </div>
                <div class="card-body">
                    <div class="accordion" id="rolePermissionAccordion">
                        @foreach ($roles as $role)
                            <div class="accordion-item">
                                <h2 class="accordion-header" id="headingRole{{ $role->id }}">
                                    <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role{{ $role->id }}">
                                        {{ $role->label }} Permission Matrix
                                    </button>
                                </h2>
                                <div id="role{{ $role->id }}" class="accordion-collapse collapse" data-bs-parent="#rolePermissionAccordion">
                                    <div class="accordion-body">
                                        @if ($canAssignRolePermissions)
                                            <form method="POST" action="{{ route('erp.rbac.roles.permissions', $role) }}">
                                                @csrf
                                                @method('PUT')
                                        @endif
                                            @foreach ($groupedPermissions as $module => $modulePermissions)
                                                <div class="permission-section">
                                                    <div class="permission-section-heading">
                                                        <h6 class="permission-section-title">{{ $module }}</h6>
                                                    </div>
                                                    <div class="permission-grid">
                                                        @foreach ($modulePermissions as $permission)
                                                            <label class="permission-card form-check">
                                                                <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id)) @disabled(! $canAssignRolePermissions)>
                                                                <span class="ms-2">
                                                                    <span class="fw-semibold">{{ $permission->label }}</span>
                                                                    <small class="text-muted">{{ $permission->name }}</small>
                                                                </span>
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endforeach
                                        @if ($canAssignRolePermissions)
                                                <button type="submit" class="btn btn-primary">Save Role Permissions</button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('modals')
    <div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('erp.rbac.users.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Create User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Name</label>
                            <input type="text" name="name" value="{{ old('name') }}" class="form-control" placeholder="Sales User" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" value="{{ old('email') }}" class="form-control" placeholder="sales@example.com" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Reporting Manager</label>
                            <select name="reporting_manager_id" class="form-select">
                                <option value="">No manager</option>
                                @foreach ($managerOptions as $manager)
                                    <option value="{{ $manager->id }}" @selected((string) old('reporting_manager_id') === (string) $manager->id)>
                                        {{ $manager->name }} - {{ $manager->email }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Password</label>
                            <input type="password" name="password" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Confirm Password</label>
                            <input type="password" name="password_confirmation" class="form-control" required>
                        </div>
                    </div>

                    <h6>Assign Roles</h6>
                    <div class="permission-grid">
                        @foreach ($roles as $role)
                            <label class="permission-card form-check">
                                <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->id }}" @checked(in_array($role->id, old('roles', [])))>
                                <span class="ms-2">
                                    <span class="fw-semibold">{{ $role->label }}</span>
                                    <small class="text-muted">{{ $role->name }}</small>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Create User</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="createRoleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('erp.rbac.roles.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Create Role</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" class="form-control" placeholder="packing_staff" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Label</label>
                        <input type="text" name="label" class="form-control" placeholder="Packing Staff" required>
                    </div>
                    <div>
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Role</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal fade" id="createPermissionModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('erp.rbac.permissions.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Create Permission</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Permission Name</label>
                        <input type="text" name="name" class="form-control" placeholder="packing.print" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Label</label>
                        <input type="text" name="label" class="form-control" placeholder="Print packing label" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Module</label>
                            <input type="text" name="module" class="form-control" placeholder="Packing" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Action</label>
                            <input type="text" name="action" class="form-control" placeholder="print" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Permission</button>
                </div>
            </form>
        </div>
    </div>

    @if ($canManageUserAccess)
    @foreach ($users as $user)
        <div class="modal fade" id="userAccessModal{{ $user->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ route('erp.rbac.users.access', $user) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-header">
                        <h5 class="modal-title">Manage Access: {{ $user->name }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <h6>Hierarchy</h6>
                        <div class="mb-3">
                            <label class="form-label">Reporting Manager</label>
                            <select name="reporting_manager_id" class="form-select">
                                <option value="">No manager</option>
                                @foreach ($managerOptions->where('id', '!=', $user->id) as $manager)
                                    <option value="{{ $manager->id }}" @selected((int) $user->reporting_manager_id === (int) $manager->id)>
                                        {{ $manager->name }} - {{ $manager->email }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <h6>Roles</h6>
                        <div class="permission-grid mb-3">
                            @foreach ($roles as $role)
                                <label class="permission-card form-check">
                                    <input class="form-check-input" type="checkbox" name="roles[]" value="{{ $role->id }}" @checked($user->roles->contains('id', $role->id))>
                                    <span class="ms-2">{{ $role->label }}</span>
                                </label>
                            @endforeach
                        </div>

                        <h6>User Permission Overrides</h6>
                        @foreach ($groupedPermissions as $module => $modulePermissions)
                            <div class="permission-section">
                                <h6 class="permission-section-title">{{ $module }}</h6>
                                <div class="row g-2">
                                    @foreach ($modulePermissions as $permission)
                                        @php
                                            $override = $user->permissionOverrides->firstWhere('permission_id', $permission->id);
                                            $overrideValue = $override ? ($override->allowed ? 'allow' : 'deny') : 'inherit';
                                        @endphp
                                        <div class="col-md-6">
                                            <label class="form-label mb-1">{{ $permission->label }}</label>
                                            <select name="overrides[{{ $permission->id }}]" class="form-select">
                                                <option value="inherit" @selected($overrideValue === 'inherit')>Inherit role permission</option>
                                                <option value="allow" @selected($overrideValue === 'allow')>Force allow</option>
                                                <option value="deny" @selected($overrideValue === 'deny')>Force deny</option>
                                            </select>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Save User Access</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach
    @endif
@endsection
