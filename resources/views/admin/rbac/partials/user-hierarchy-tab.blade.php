@php
    $managedUserCount = $users->whereNotNull('reporting_manager_id')->count();
    $rootUserCount = collect($userHierarchy ?? [])->count();
@endphp

<style>
    .hierarchy-shell {
        overflow: hidden;
        border-radius: .85rem;
        background: #f8fafc;
    }

    .hierarchy-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 16px 18px;
        border-bottom: 1px solid rgba(15, 23, 42, .08);
        background: #ffffff;
    }

    .hierarchy-title {
        margin: 0;
        color: #0f172a;
        font-size: 14px;
        font-weight: 800;
    }

    .hierarchy-subtitle {
        margin: 2px 0 0;
        color: #64748b;
        font-size: 12px;
        font-weight: 600;
    }

    .hierarchy-toolbar-stats {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 8px;
    }

    .hierarchy-stat-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        min-height: 34px;
        padding: 7px 10px;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 8px;
        background: #f8fafc;
        color: #334155;
        font-size: 12px;
        font-weight: 700;
    }

    .hierarchy-canvas {
        overflow-x: auto;
        padding: 26px 18px 30px;
    }

    .hierarchy-tree,
    .hierarchy-children {
        position: relative;
        display: flex;
        justify-content: center;
        gap: 18px;
        min-width: max-content;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .hierarchy-node-item {
        position: relative;
        display: flex;
        flex-direction: column;
        align-items: center;
        padding-top: 24px;
    }

    .hierarchy-tree > .hierarchy-node-item {
        padding-top: 0;
    }

    .hierarchy-children {
        margin-top: 24px;
        padding-top: 24px;
    }

    .hierarchy-children::before {
        content: "";
        position: absolute;
        top: 0;
        left: 50%;
        width: 1px;
        height: 24px;
        background: #cbd5e1;
    }

    .hierarchy-children > .hierarchy-node-item::before {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 1px;
        background: #cbd5e1;
    }

    .hierarchy-children > .hierarchy-node-item:first-child::before {
        left: 50%;
    }

    .hierarchy-children > .hierarchy-node-item:last-child::before {
        right: 50%;
    }

    .hierarchy-children > .hierarchy-node-item:only-child::before {
        display: none;
    }

    .hierarchy-children > .hierarchy-node-item::after {
        content: "";
        position: absolute;
        top: 0;
        left: 50%;
        width: 1px;
        height: 24px;
        background: #cbd5e1;
    }

    .hierarchy-person-card {
        width: 250px;
        border: 1px solid rgba(20, 184, 166, .24);
        border-radius: 8px;
        background: linear-gradient(180deg, #ffffff 0%, #f8fffd 100%);
        box-shadow: 0 10px 28px rgba(15, 23, 42, .08);
        padding: 12px;
    }

    .hierarchy-person-card.is-inactive {
        border-color: rgba(148, 163, 184, .35);
        background: #ffffff;
        opacity: .72;
    }

    .hierarchy-person-top {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .hierarchy-avatar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 42px;
        height: 42px;
        flex: 0 0 42px;
        border-radius: 8px;
        background: linear-gradient(135deg, #0f766e, #16a34a);
        color: #ffffff;
        font-size: 13px;
        font-weight: 800;
        box-shadow: 0 8px 16px rgba(15, 118, 110, .18);
    }

    .hierarchy-person-main {
        min-width: 0;
    }

    .hierarchy-name,
    .hierarchy-email {
        display: block;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .hierarchy-name {
        color: #0f172a;
        font-size: 13px;
        font-weight: 800;
    }

    .hierarchy-email {
        color: #64748b;
        font-size: 11.5px;
        font-weight: 600;
    }

    .hierarchy-person-meta {
        display: grid;
        grid-template-columns: 1fr 88px;
        gap: 8px;
        margin-top: 12px;
    }

    .hierarchy-role,
    .hierarchy-count {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        min-width: 0;
        min-height: 30px;
        padding: 6px 8px;
        border-radius: 7px;
        background: #eefdf7;
        color: #0f766e;
        font-size: 11px;
        font-weight: 800;
    }

    .hierarchy-role {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .hierarchy-count {
        justify-content: center;
        background: #eff6ff;
        color: #2563eb;
    }

    .hierarchy-person-actions {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-top: 10px;
    }

    .hierarchy-manage-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 30px;
        height: 30px;
        padding: 0;
        border-radius: 8px;
    }

    .hierarchy-empty {
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 260px;
        color: #64748b;
        font-weight: 700;
    }

    @media (max-width: 767.98px) {
        .hierarchy-toolbar {
            align-items: flex-start;
            flex-direction: column;
        }

        .hierarchy-toolbar-stats {
            justify-content: flex-start;
        }

        .hierarchy-person-card {
            width: 230px;
        }
    }
</style>

<div class="um-section-card hierarchy-shell">
    <div class="hierarchy-toolbar">
        <div>
            <h6 class="hierarchy-title"><i class="ti ti-sitemap me-2 text-success"></i>User Hierarchy</h6>
        </div>
        <div class="hierarchy-toolbar-stats">
            <span class="hierarchy-stat-pill"><i class="ti ti-users"></i>{{ $users->count() }} users</span>
            <span class="hierarchy-stat-pill"><i class="ti ti-git-branch"></i>{{ $managedUserCount }} reporting links</span>
            <span class="hierarchy-stat-pill"><i class="ti ti-crown"></i>{{ $rootUserCount }} top level</span>
        </div>
    </div>

    <div class="hierarchy-canvas">
        @if (collect($userHierarchy ?? [])->isNotEmpty())
            <ul class="hierarchy-tree">
                @foreach ($userHierarchy as $node)
                    @include('admin.rbac.partials.user-hierarchy-node', ['node' => $node])
                @endforeach
            </ul>
        @else
            <div class="hierarchy-empty">
                <span><i class="ti ti-users-group me-2"></i>No users available for hierarchy.</span>
            </div>
        @endif
    </div>
</div>
