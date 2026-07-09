@php
    $moduleAccents = ['#2563eb', '#16a34a', '#d97706', '#9333ea', '#0891b2', '#dc2626', '#4f46e5', '#0d9488'];
@endphp

<div class="um-section-header">
    <h6><i class="ti ti-key me-2 text-warning"></i>Permission Catalog</h6>
    <div class="input-group input-group-sm" style="max-width: 320px;">
        <span class="input-group-text bg-white"><i class="ti ti-search"></i></span>
        <input type="text" class="form-control" id="permissionCatalogSearch" placeholder="Search module, label or key...">
    </div>
</div>

<div class="p-3 permission-catalog-list" id="permissionCatalogList">
    @foreach ($groupedPermissions as $module => $modulePermissions)
        @php $accent = $moduleAccents[$loop->index % count($moduleAccents)]; @endphp
        <div class="permission-group-row" style="--um-accent: {{ $accent }};">
            <h6 class="permission-group-title">
                <span>{{ $module }}</span>
                <span class="badge rounded-pill bg-light text-dark ms-auto">{{ $modulePermissions->count() }}</span>
            </h6>
            <div class="permission-grid catalog-grid">
                @foreach ($modulePermissions as $permission)
                    <div class="permission-item permission-chip" data-search="{{ mb_strtolower($module.' '.$permission->label.' '.$permission->name) }}">
                        <span class="permission-chip-dot {{ $permission->is_active ? '' : 'is-inactive' }}"></span>
                        <span class="permission-chip-text">
                            <span class="fw-semibold">{{ $permission->label }}</span>
                            <code>{{ $permission->name }}</code>
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
    <p class="text-muted text-center py-4 mb-0 d-none" id="permissionCatalogEmpty">No permissions match your search.</p>
</div>

<style>
    .permission-catalog-list .permission-group-row {
        border-left: 3px solid var(--um-accent, #198754);
    }

    .permission-catalog-list .permission-group-title span:first-child {
        color: var(--um-accent, #334155);
    }

    .catalog-grid {
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    }

    .permission-chip {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border: 1px solid rgba(15, 23, 42, .08);
        border-radius: 8px;
        background: #f8fafc;
    }

    .permission-chip-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #22c55e;
        flex-shrink: 0;
    }

    .permission-chip-dot.is-inactive {
        background: #cbd5e1;
    }

    .permission-chip-text {
        min-width: 0;
    }

    .permission-chip-text .fw-semibold {
        display: block;
        font-size: 12.5px;
        color: #0f172a;
    }

    .permission-chip-text code {
        font-size: 10.5px;
    }
</style>

<script>
    document.getElementById('permissionCatalogSearch')?.addEventListener('input', function (event) {
        const term = event.target.value.trim().toLowerCase();
        let visibleCount = 0;

        document.querySelectorAll('.permission-group-row').forEach(function (group) {
            const items = group.querySelectorAll('.permission-item');
            let groupHasMatch = false;

            items.forEach(function (item) {
                const matches = term === '' || item.dataset.search.includes(term);
                item.classList.toggle('is-hidden', !matches);
                if (matches) {
                    groupHasMatch = true;
                    visibleCount++;
                }
            });

            group.classList.toggle('is-hidden', !groupHasMatch);
        });

        document.getElementById('permissionCatalogEmpty')?.classList.toggle('d-none', visibleCount !== 0);
    });
</script>
