<div class="row g-3">
    <div class="col-xl-5">
        <div class="um-section-card">
            <div class="um-section-header">
                <h6><i class="ti ti-user-shield me-2 text-primary"></i>Roles</h6>
            </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="thead-light">
                    <tr>
                        <th>Role</th>
                        <th>Permissions</th>
                        <th>Users</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td>
                                <strong>{{ $role->label }}</strong>
                                <small class="d-block text-muted">{{ $role->name }}</small>
                                @if ($role->is_system)
                                    <span class="badge bg-secondary-transparent text-secondary mt-1">System</span>
                                @endif
                            </td>
                            <td>{{ $role->permissions_count }}</td>
                            <td>{{ $role->users_count }}</td>
                            <td>
                                <span class="badge {{ $role->is_active ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger' }}">
                                    {{ $role->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="btn btn-sm btn-light rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="ti ti-dots"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        @if (user_can('roles.edit'))
                                            <li>
                                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#editRoleModal{{ $role->id }}">
                                                    <i class="ti ti-pencil me-2"></i>Edit role
                                                </a>
                                            </li>
                                        @endif
                                        @if (user_can('roles.clone'))
                                            <li>
                                                <a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#cloneRoleModal"
                                                    data-clone-role
                                                    data-clone-role-action="{{ route('erp.rbac.roles.clone', $role) }}"
                                                    data-clone-role-label="{{ $role->label }}">
                                                    <i class="ti ti-copy me-2"></i>Clone role
                                                </a>
                                            </li>
                                        @endif
                                        @if (user_can('roles.delete') && ! $role->is_system)
                                            <li>
                                                <form method="POST" action="{{ route('erp.rbac.roles.destroy', $role) }}" onsubmit="return confirm('Remove role {{ $role->label }}? Reassign its users first.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="dropdown-item text-danger" type="submit">
                                                        <i class="ti ti-trash me-2"></i>Delete role
                                                    </button>
                                                </form>
                                            </li>
                                        @endif
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($trashedRoles->isNotEmpty())
            <div class="border-top p-3">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#trashedRolesPanel">
                    <i class="ti ti-trash me-1"></i>Removed Roles ({{ $trashedRoles->count() }})
                </button>
                <div class="collapse mt-2" id="trashedRolesPanel">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="thead-light">
                                <tr>
                                    <th>Role</th>
                                    <th>Removed</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($trashedRoles as $role)
                                    <tr>
                                        <td>
                                            <span class="fw-semibold">{{ $role->label }}</span>
                                            <small class="d-block text-muted">{{ $role->name }}</small>
                                        </td>
                                        <td>{{ $role->deleted_at?->format('d M Y H:i') }}</td>
                                        <td class="text-end">
                                            @if (user_can('roles.delete'))
                                                <form method="POST" action="{{ route('erp.rbac.roles.restore', $role->id) }}" class="d-inline">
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
        </div>
    </div>

    <div class="col-xl-7">
        <div class="um-section-card">
            <div class="um-section-header">
                <h6><i class="ti ti-key me-2 text-warning"></i>Permission Matrix by Role</h6>
            </div>
            <div class="accordion accordion-flush" id="rolePermissionAccordion">
                @foreach ($roles as $role)
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="headingRole{{ $role->id }}">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#role{{ $role->id }}">
                                <span class="flex-grow-1">{{ $role->label }}</span>
                                <span class="badge bg-light text-dark me-2">{{ $role->permissions_count }} permissions</span>
                            </button>
                        </h2>
                        <div id="role{{ $role->id }}" class="accordion-collapse collapse" data-bs-parent="#rolePermissionAccordion">
                            <div class="accordion-body">
                                <form method="POST" action="{{ route('erp.rbac.roles.permissions', $role) }}">
                                    @csrf
                                    @method('PUT')
                                    @if (($dashboardPermissions ?? collect())->isNotEmpty())
                                        <div class="permission-section" data-permission-section>
                                            <div class="permission-section-heading">
                                                <h6 class="permission-section-title">Dashboard Access</h6>
                                                <div class="permission-section-actions">
                                                    <button type="button" class="btn btn-sm permission-select-section">Select all</button>
                                                    <button type="button" class="btn btn-sm permission-clear-section">Clear</button>
                                                </div>
                                            </div>
                                            <div class="permission-grid">
                                                @foreach ($dashboardPermissions as $permission)
                                                    <label class="permission-card form-check">
                                                        <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))>
                                                        <span class="permission-card-text">
                                                            <span class="fw-semibold">{{ $permission->label }}</span>
                                                            <small class="text-muted">{{ $permission->name }}</small>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    @foreach ($groupedPermissions->reject(fn ($permissions, $module) => strcasecmp((string) $module, 'Dashboard') === 0) as $module => $modulePermissions)
                                        <div class="permission-section" data-permission-section>
                                            <div class="permission-section-heading">
                                                <h6 class="permission-section-title">{{ $module }}</h6>
                                                <div class="permission-section-actions">
                                                    <button type="button" class="btn btn-sm permission-select-section">Select all</button>
                                                    <button type="button" class="btn btn-sm permission-clear-section">Clear</button>
                                                </div>
                                            </div>
                                            <div class="permission-grid">
                                                @foreach ($modulePermissions as $permission)
                                                    <label class="permission-card form-check">
                                                        <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($role->permissions->contains('id', $permission->id))>
                                                        <span class="permission-card-text">
                                                            <span class="fw-semibold">{{ $permission->label }}</span>
                                                            <small class="text-muted">{{ $permission->name }}</small>
                                                        </span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endforeach
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-device-floppy me-1"></i>Save Role Permissions
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

@foreach ($roles as $role)
    <div class="modal fade" id="editRoleModal{{ $role->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('erp.rbac.roles.update', $role) }}">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h5 class="modal-title">Edit Role: {{ $role->label }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Name</label>
                        <input type="text" name="name" value="{{ $role->name }}" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Label</label>
                        <input type="text" name="label" value="{{ $role->label }}" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3">{{ $role->description }}</textarea>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="roleActive{{ $role->id }}" @checked($role->is_active)>
                        <label class="form-check-label" for="roleActive{{ $role->id }}">Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
@endforeach

<script>
    document.addEventListener('click', function (event) {
        const selectButton = event.target.closest('.permission-select-section');
        const clearButton = event.target.closest('.permission-clear-section');

        if (!selectButton && !clearButton) {
            return;
        }

        const section = event.target.closest('[data-permission-section]');
        if (!section) {
            return;
        }

        section.querySelectorAll('.permission-checkbox').forEach(function (checkbox) {
            checkbox.checked = Boolean(selectButton);
        });
    });
</script>
