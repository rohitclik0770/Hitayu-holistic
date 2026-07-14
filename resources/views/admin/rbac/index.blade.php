@extends('admin.layouts.app')

@section('page-title', 'User Management')
@section('page-subtitle', '')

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
    <style>
        .um-tabs {
            gap: .5rem;
            padding-bottom: .25rem;
        }

        .um-tabs .nav-link {
            display: inline-flex;
            align-items: center;
            border: 1px solid var(--bs-border-color);
            border-radius: .5rem;
            color: var(--bs-body-color);
            font-weight: 600;
            padding: .65rem 1rem;
            transition: all .15s ease-in-out;
        }

        .um-tabs .nav-link:hover {
            border-color: var(--bs-primary);
            color: var(--bs-primary);
            background: rgba(var(--bs-primary-rgb), .08);
        }

        .um-tabs .nav-link.active {
            color: #fff;
            background: var(--bs-primary);
            border-color: var(--bs-primary);
            box-shadow: 0 .35rem .9rem rgba(var(--bs-primary-rgb), .18);
        }

        .um-tabs .badge {
            font-weight: 700;
            min-width: 1.6rem;
        }

        .um-section-card {
            border: 1px solid rgba(15, 23, 42, .08);
            border-radius: .75rem;
            background: #fff;
            height: 100%;
        }

        .um-section-card .um-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            padding: .9rem 1.1rem;
            border-bottom: 1px solid rgba(15, 23, 42, .06);
        }

        .um-section-card .um-section-header h6 {
            margin: 0;
            font-weight: 700;
            font-size: 13.5px;
            color: #0f172a;
        }
    </style>

    @php
        $inactiveUserCount = $users->where('is_active', false)->count();
        $systemRoleCount = $roles->where('is_system', true)->count();
        $moduleCount = $groupedPermissions->count();
    @endphp

    <div class="row g-3 um-stat-row">
        <div class="col-xl-3 col-sm-6">
            <div class="um-stat-card">
                <span class="um-stat-icon" style="--um-stat-grad-a:#22c55e; --um-stat-grad-b:#16a34a;"><i class="ti ti-users"></i></span>
                <div class="um-stat-body">
                    <h4>{{ $users->count() }}</h4>
                    <p>Users</p>
                    <small>{{ $inactiveUserCount }} inactive</small>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6">
            <div class="um-stat-card">
                <span class="um-stat-icon" style="--um-stat-grad-a:#3b82f6; --um-stat-grad-b:#2563eb;"><i class="ti ti-user-shield"></i></span>
                <div class="um-stat-body">
                    <h4>{{ $roles->count() }}</h4>
                    <p>Roles</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6">
            <div class="um-stat-card">
                <span class="um-stat-icon" style="--um-stat-grad-a:#f59e0b; --um-stat-grad-b:#d97706;"><i class="ti ti-key"></i></span>
                <div class="um-stat-body">
                    <h4>{{ $permissions->count() }}</h4>
                    <p>Permissions</p>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-sm-6">
            <div class="um-stat-card">
                <span class="um-stat-icon" style="--um-stat-grad-a:#a855f7; --um-stat-grad-b:#9333ea;"><i class="ti ti-layout-grid"></i></span>
                <div class="um-stat-body">
                    <h4>{{ $moduleCount }}</h4>
                    <p>Modules Covered</p>
                </div>
            </div>
        </div>
    </div>

    <style>
        .um-stat-card {
            display: flex;
            align-items: center;
            gap: 14px;
            height: 100%;
            padding: 16px;
            border: 1px solid rgba(15, 23, 42, .07);
            border-radius: .85rem;
            background: #fff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .04);
            transition: box-shadow .15s ease, transform .15s ease;
        }

        .um-stat-card:hover {
            box-shadow: 0 10px 24px rgba(15, 23, 42, .08);
            transform: translateY(-2px);
        }

        .um-stat-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 48px;
            height: 48px;
            flex-shrink: 0;
            border-radius: .7rem;
            background: linear-gradient(135deg, var(--um-stat-grad-a), var(--um-stat-grad-b));
            color: #fff;
            font-size: 22px;
            box-shadow: 0 6px 14px -4px var(--um-stat-grad-b);
        }

        .um-stat-body {
            min-width: 0;
        }

        .um-stat-body h4 {
            margin: 0;
            font-size: 22px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.1;
        }

        .um-stat-body p {
            margin: 2px 0 0;
            font-size: 12.5px;
            font-weight: 600;
            color: #475569;
        }

        .um-stat-body small {
            display: block;
            margin-top: 2px;
            font-size: 11px;
            color: #94a3b8;
        }
    </style>

    <ul class="nav nav-pills flex-nowrap overflow-auto um-tabs mt-3 mb-2" id="userMgmtTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="users-tab-btn" data-bs-toggle="tab" data-bs-target="#users-tab" type="button" role="tab">
                <i class="ti ti-users me-2"></i>Users
                <span class="badge rounded-pill bg-white text-primary ms-2">{{ $users->count() }}</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="roles-tab-btn" data-bs-toggle="tab" data-bs-target="#roles-tab" type="button" role="tab">
                <i class="ti ti-user-shield me-2"></i>Roles &amp; Permission Matrix
                <span class="badge rounded-pill bg-light text-dark ms-2">{{ $roles->count() }}</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="hierarchy-tab-btn" data-bs-toggle="tab" data-bs-target="#hierarchy-tab" type="button" role="tab">
                <i class="ti ti-sitemap me-2"></i>User Hierarchy
                <span class="badge rounded-pill bg-light text-dark ms-2">{{ $users->count() }}</span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="permissions-tab-btn" data-bs-toggle="tab" data-bs-target="#permissions-tab" type="button" role="tab">
                <i class="ti ti-key me-2"></i>Permission Catalog
                <span class="badge rounded-pill bg-light text-dark ms-2">{{ $permissions->count() }}</span>
            </button>
        </li>
    </ul>

    <div class="tab-content" id="userMgmtTabsContent">
        <div class="tab-pane fade show active" id="users-tab" role="tabpanel">
            <div class="um-section-card">
                @include('admin.rbac.partials.users-tab')
            </div>
        </div>
        <div class="tab-pane fade" id="roles-tab" role="tabpanel">
            @include('admin.rbac.partials.roles-tab')
        </div>
        <div class="tab-pane fade" id="hierarchy-tab" role="tabpanel">
            @include('admin.rbac.partials.user-hierarchy-tab')
        </div>
        <div class="tab-pane fade" id="permissions-tab" role="tabpanel">
            <div class="um-section-card">
                @include('admin.rbac.partials.permissions-tab')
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
                                <span class="permission-card-text">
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

    <div class="modal fade" id="cloneRoleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" id="cloneRoleForm" action="#">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Clone Role: <span id="cloneRoleSourceLabel"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <label class="form-label">New Role Label</label>
                    <input type="text" name="label" class="form-control" placeholder="e.g. Senior Packing Staff" required>
                    <p class="text-muted small mt-2 mb-0">All permissions from the source role will be copied to the new role.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Clone Role</button>
                </div>
            </form>
        </div>
    </div>

    @include('admin.rbac.partials.user-edit-offcanvas')

    <script>
        document.addEventListener('click', function(event) {
            const cloneTrigger = event.target.closest('[data-clone-role]');
            if (cloneTrigger) {
                const form = document.getElementById('cloneRoleForm');
                form.action = cloneTrigger.dataset.cloneRoleAction;
                document.getElementById('cloneRoleSourceLabel').textContent = cloneTrigger.dataset.cloneRoleLabel;
            }
        });
    </script>
@endsection
