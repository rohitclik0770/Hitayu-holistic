@php
    $nodeUser = $node['user'];
    $reports = collect($node['reports'] ?? []);
    $initials = collect(preg_split('/\s+/', trim($nodeUser->name)))->filter()->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->take(2)->implode('') ?: '?';
    $primaryRole = $nodeUser->roles->first();
    $overridesPayload = $nodeUser->permissionOverrides->mapWithKeys(fn ($override) => [$override->permission_id => $override->allowed ? 'allow' : 'deny']);
@endphp

<li class="hierarchy-node-item">
    <div class="hierarchy-person-card {{ $nodeUser->is_active ? '' : 'is-inactive' }}">
        <div class="hierarchy-person-top">
            <span class="hierarchy-avatar">{{ $initials }}</span>
            <div class="hierarchy-person-main">
                <span class="hierarchy-name">{{ $nodeUser->name }}</span>
                <span class="hierarchy-email">{{ $nodeUser->email }}</span>
            </div>
        </div>
        <div class="hierarchy-person-meta">
            <span class="hierarchy-role">
                <i class="ti ti-id-badge"></i>
                {{ $primaryRole?->label ?? 'No role' }}
            </span>
            <span class="hierarchy-count">
                <i class="ti ti-users"></i>
                {{ $reports->count() }} direct
            </span>
        </div>
        <div class="hierarchy-person-actions">
            <span class="badge {{ $nodeUser->is_active ? 'bg-success-transparent text-success' : 'bg-danger-transparent text-danger' }}">
                {{ $nodeUser->is_active ? 'Active' : 'Inactive' }}
            </span>
            @if (user_can('users.edit') || user_can('users.permissions'))
                <button type="button" class="btn btn-sm btn-light hierarchy-manage-btn"
                    data-bs-toggle="offcanvas" data-bs-target="#userEditOffcanvas"
                    data-user="{{ json_encode($nodeUser->only(['id', 'name', 'email', 'phone', 'is_active', 'reporting_manager_id'])) }}"
                    data-user-roles="{{ json_encode($nodeUser->roles->pluck('id')) }}"
                    data-user-overrides="{{ json_encode($overridesPayload) }}">
                    <i class="ti ti-settings"></i>
                </button>
            @endif
        </div>
    </div>

    @if ($reports->isNotEmpty())
        <ul class="hierarchy-children">
            @foreach ($reports as $childNode)
                @include('admin.rbac.partials.user-hierarchy-node', ['node' => $childNode])
            @endforeach
        </ul>
    @endif
</li>
