<div class="offcanvas offcanvas-end um-offcanvas" tabindex="-1" id="userEditOffcanvas" aria-labelledby="userEditOffcanvasLabel">
    <div class="offcanvas-header border-bottom">
        <div class="d-flex align-items-center gap-2">
            <span class="um-avatar" id="userEditOffcanvasAvatar">?</span>
            <div>
                <h5 class="offcanvas-title mb-0" id="userEditOffcanvasLabel">Manage User</h5>
                <small class="text-muted" id="userEditOffcanvasEmail"></small>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">
        @if (user_can('users.edit'))
            <div class="um-offcanvas-section-title"><i class="ti ti-id-badge me-2 text-primary"></i>Profile</div>
            <form method="POST" id="userProfileForm" action="#" class="um-offcanvas-section">
                @csrf
                @method('PUT')
                <div class="mb-2">
                    <label class="form-label">Name</label>
                    <input type="text" name="name" id="userProfileName" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" id="userProfileEmail" class="form-control" required>
                </div>
                <div class="mb-2">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" id="userProfilePhone" class="form-control">
                </div>
                <div class="row">
                    <div class="col-6 mb-2">
                        <label class="form-label">New Password</label>
                        <input type="password" name="password" class="form-control" placeholder="Leave blank to keep current">
                    </div>
                    <div class="col-6 mb-2">
                        <label class="form-label">Confirm Password</label>
                        <input type="password" name="password_confirmation" class="form-control">
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-primary"><i class="ti ti-device-floppy me-1"></i>Save Profile</button>
            </form>
        @endif

        @if (user_can('users.permissions'))
            <div class="um-offcanvas-section-title"><i class="ti ti-sitemap me-2 text-info"></i>Hierarchy &amp; Roles</div>
            <form method="POST" id="userAccessForm" action="#" class="um-offcanvas-section">
                @csrf
                @method('PUT')
                <div class="mb-2">
                    <label class="form-label">Reporting Manager</label>
                    <select name="reporting_manager_id" id="userProfileManager" class="form-select">
                        <option value="">No manager</option>
                        @foreach ($managerOptions as $manager)
                            <option value="{{ $manager->id }}" data-manager-option>{{ $manager->name }} - {{ $manager->email }}</option>
                        @endforeach
                    </select>
                </div>

                <label class="form-label">Roles</label>
                <div class="permission-grid mb-3" id="userRolesGrid">
                    @foreach ($roles as $role)
                        <label class="permission-card form-check">
                            <input class="form-check-input user-role-checkbox" type="checkbox" name="roles[]" value="{{ $role->id }}">
                            <span class="permission-card-text fw-semibold">{{ $role->label }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="um-offcanvas-section-title mt-3"><i class="ti ti-key me-2 text-warning"></i>Permission Overrides</div>
                <p class="text-muted small mb-2">Inherit follows the user's role permissions. Force allow/deny overrides the role for this user only. Modules with an active override expand automatically.</p>
                @if (($dashboardPermissions ?? collect())->isNotEmpty())
                    <div class="permission-override-dashboard mb-3">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <span class="fw-semibold">Dashboard Access</span>
                            <span class="badge bg-light text-dark">{{ $dashboardPermissions->count() }} dashboards</span>
                        </div>
                        @foreach ($dashboardPermissions as $permission)
                            <div class="permission-override-row">
                                <div class="permission-override-label">
                                    <span class="fw-semibold">{{ $permission->label }}</span>
                                    <small class="text-muted d-block">{{ $permission->name }}</small>
                                </div>
                                <select name="overrides[{{ $permission->id }}]" class="form-select form-select-sm user-override-select" data-permission-id="{{ $permission->id }}" data-module="dashboard">
                                    <option value="inherit">Inherit</option>
                                    <option value="allow">Force allow</option>
                                    <option value="deny">Force deny</option>
                                </select>
                            </div>
                        @endforeach
                    </div>
                @endif
                <div class="accordion accordion-flush um-override-accordion" id="userOverrideAccordion">
                    @foreach ($groupedPermissions->reject(fn ($permissions, $module) => strcasecmp((string) $module, 'Dashboard') === 0) as $module => $modulePermissions)
                        @php $moduleKey = \Illuminate\Support\Str::slug($module); @endphp
                        <div class="accordion-item" data-override-module="{{ $moduleKey }}">
                            <h2 class="accordion-header">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#override-{{ $moduleKey }}">
                                    <span class="flex-grow-1">{{ $module }}</span>
                                    <span class="badge bg-light text-dark me-2 module-override-count" data-module-count="{{ $moduleKey }}">{{ $modulePermissions->count() }} permissions</span>
                                </button>
                            </h2>
                            <div id="override-{{ $moduleKey }}" class="accordion-collapse collapse" data-bs-parent="#userOverrideAccordion">
                                <div class="accordion-body p-2">
                                    @foreach ($modulePermissions as $permission)
                                        <div class="permission-override-row">
                                            <div class="permission-override-label">
                                                <span class="fw-semibold">{{ $permission->label }}</span>
                                                <small class="text-muted d-block">{{ $permission->name }}</small>
                                            </div>
                                            <select name="overrides[{{ $permission->id }}]" class="form-select form-select-sm user-override-select" data-permission-id="{{ $permission->id }}" data-module="{{ $moduleKey }}">
                                                <option value="inherit">Inherit</option>
                                                <option value="allow">Force allow</option>
                                                <option value="deny">Force deny</option>
                                            </select>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <button type="submit" class="btn btn-sm btn-primary mt-3"><i class="ti ti-device-floppy me-1"></i>Save Access &amp; Permissions</button>
            </form>
        @endif
    </div>
</div>

<style>
    .um-offcanvas {
        width: 560px;
    }

    .um-offcanvas .um-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 13px;
        flex-shrink: 0;
    }

    .um-offcanvas-section-title {
        display: flex;
        align-items: center;
        margin-bottom: 10px;
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
    }

    .um-offcanvas-section {
        padding-bottom: 18px;
        margin-bottom: 18px;
        border-bottom: 1px solid rgba(15, 23, 42, .08);
    }

    .um-offcanvas-section:last-child {
        border-bottom: 0;
        margin-bottom: 0;
    }

    .um-override-accordion .accordion-button {
        padding: .6rem .9rem;
        font-size: 12.5px;
        font-weight: 700;
        color: #0f172a;
    }

    .um-override-accordion .accordion-button:not(.collapsed) {
        background: #f0fdf4;
        color: #15803d;
        box-shadow: none;
    }

    .um-override-accordion .accordion-body {
        background: #f8fafc;
    }

    .permission-override-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 7px 6px;
        border-bottom: 1px solid rgba(15, 23, 42, .06);
    }

    .permission-override-row:last-child {
        border-bottom: 0;
    }

    .permission-override-label {
        min-width: 0;
    }

    .permission-override-label .fw-semibold {
        display: block;
        font-size: 12.5px;
    }

    .permission-override-label small {
        font-size: 10.5px;
    }

    .permission-override-row .user-override-select {
        flex: 0 0 auto;
        width: 150px;
    }

    .permission-override-dashboard {
        padding: 10px;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 8px;
        background: #f8fafc;
    }

    .permission-override-row:has(.user-override-select[data-overridden="true"]) {
        background: #fffbeb;
        border-radius: 6px;
    }
</style>

<script>
    (function () {
        const profileUrlTemplate = @json(route('erp.rbac.users.update', ['user' => '__ID__']));
        const accessUrlTemplate = @json(route('erp.rbac.users.access', ['user' => '__ID__']));
        const offcanvasEl = document.getElementById('userEditOffcanvas');

        if (!offcanvasEl) {
            return;
        }

        offcanvasEl.addEventListener('show.bs.offcanvas', function (event) {
            const trigger = event.relatedTarget;
            if (!trigger) {
                return;
            }

            const user = JSON.parse(trigger.dataset.user || '{}');
            const roleIds = JSON.parse(trigger.dataset.userRoles || '[]').map(String);
            const overrides = JSON.parse(trigger.dataset.userOverrides || '{}');

            document.getElementById('userEditOffcanvasLabel').textContent = user.name || 'Manage User';
            document.getElementById('userEditOffcanvasEmail').textContent = user.email || '';
            document.getElementById('userEditOffcanvasAvatar').textContent = (user.name || '?')
                .split(/\s+/).filter(Boolean).map(function (part) { return part[0].toUpperCase(); }).slice(0, 2).join('');

            const profileForm = document.getElementById('userProfileForm');
            if (profileForm) {
                profileForm.action = profileUrlTemplate.replace('__ID__', user.id);
                document.getElementById('userProfileName').value = user.name || '';
                document.getElementById('userProfileEmail').value = user.email || '';
                document.getElementById('userProfilePhone').value = user.phone || '';
            }

            const accessForm = document.getElementById('userAccessForm');
            if (accessForm) {
                accessForm.action = accessUrlTemplate.replace('__ID__', user.id);

                const managerSelect = document.getElementById('userProfileManager');
                managerSelect.value = user.reporting_manager_id ? String(user.reporting_manager_id) : '';
                managerSelect.querySelectorAll('[data-manager-option]').forEach(function (option) {
                    option.disabled = option.value === String(user.id);
                });

                document.querySelectorAll('.user-role-checkbox').forEach(function (checkbox) {
                    checkbox.checked = roleIds.includes(checkbox.value);
                });

                const overriddenModules = new Set();

                document.querySelectorAll('.user-override-select').forEach(function (select) {
                    const permissionId = select.dataset.permissionId;
                    const value = overrides[permissionId] || 'inherit';
                    select.value = value;

                    if (value === 'inherit') {
                        select.removeAttribute('data-overridden');
                    } else {
                        select.setAttribute('data-overridden', 'true');
                        overriddenModules.add(select.dataset.module);
                    }
                });

                document.querySelectorAll('[data-module-count]').forEach(function (badge) {
                    const moduleKey = badge.dataset.moduleCount;
                    const total = document.querySelectorAll('.user-override-select[data-module="' + moduleKey + '"]').length;
                    const overriddenCount = document.querySelectorAll('.user-override-select[data-module="' + moduleKey + '"][data-overridden="true"]').length;
                    badge.textContent = overriddenCount > 0 ? overriddenCount + ' overridden of ' + total : total + ' permissions';
                    badge.classList.toggle('bg-warning-transparent', overriddenCount > 0);
                    badge.classList.toggle('text-warning', overriddenCount > 0);
                    badge.classList.toggle('bg-light', overriddenCount === 0);
                    badge.classList.toggle('text-dark', overriddenCount === 0);
                });

                document.querySelectorAll('[data-override-module]').forEach(function (item) {
                    const collapseEl = item.querySelector('.accordion-collapse');
                    const buttonEl = item.querySelector('.accordion-button');

                    if (!collapseEl || !buttonEl) {
                        return;
                    }

                    const shouldExpand = overriddenModules.has(item.dataset.overrideModule);
                    collapseEl.classList.toggle('show', shouldExpand);
                    buttonEl.classList.toggle('collapsed', !shouldExpand);
                });
            }
        });

        document.addEventListener('change', function (event) {
            if (!event.target.classList.contains('user-override-select')) {
                return;
            }

            const select = event.target;
            if (select.value === 'inherit') {
                select.removeAttribute('data-overridden');
            } else {
                select.setAttribute('data-overridden', 'true');
            }

            const moduleKey = select.dataset.module;
            const badge = document.querySelector('[data-module-count="' + moduleKey + '"]');
            if (!badge) {
                return;
            }

            const total = document.querySelectorAll('.user-override-select[data-module="' + moduleKey + '"]').length;
            const overriddenCount = document.querySelectorAll('.user-override-select[data-module="' + moduleKey + '"][data-overridden="true"]').length;
            badge.textContent = overriddenCount > 0 ? overriddenCount + ' overridden of ' + total : total + ' permissions';
            badge.classList.toggle('bg-warning-transparent', overriddenCount > 0);
            badge.classList.toggle('text-warning', overriddenCount > 0);
            badge.classList.toggle('bg-light', overriddenCount === 0);
            badge.classList.toggle('text-dark', overriddenCount === 0);
        });
    })();
</script>
