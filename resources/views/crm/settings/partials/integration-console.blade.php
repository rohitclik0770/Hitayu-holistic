@php
    $providerCount = $providers->count();
    $readyCount = $providers->where('status', 'ready')->count();
    $missingCount = $providers->sum('missing_required_count');
    $toggleCount = $providers->sum(fn ($provider) => $provider['toggles']->count());
    $enabledToggleCount = $providers->sum(fn ($provider) => $provider['toggles']->where('enabled', true)->count());
    $configuredKeyCount = $providers->sum('configured_count');
    $totalKeyCount = $providers->sum('total_count');
@endphp

<div class="page-wrapper integration-console">
    <div class="content">
        <div class="integration-hero border rounded-3 shadow-sm p-3 p-lg-4 mb-3">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div>
                    <div class="integration-eyebrow mb-1">Control Center</div>
                    <h4 class="fw-bold mb-1">Integration Settings</h4>
                    <p class="text-muted mb-0">Manage provider credentials, sync gates and live webhook permissions from one dynamic console.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <div class="integration-metric bg-white border rounded-3 px-3 py-2"><span class="d-block text-muted fs-12 mb-1">Providers</span><strong class="fs-20">{{ $readyCount }}/{{ $providerCount }}</strong></div>
                    <div class="integration-metric bg-white border rounded-3 px-3 py-2"><span class="d-block text-muted fs-12 mb-1">Feature Gates</span><strong class="fs-20">{{ $enabledToggleCount }}/{{ $toggleCount }}</strong></div>
                    <div class="integration-metric bg-white border rounded-3 px-3 py-2"><span class="d-block text-muted fs-12 mb-1">Keys Set</span><strong class="fs-20">{{ $configuredKeyCount }}/{{ $totalKeyCount }}</strong></div>
                    <div class="integration-metric bg-white border rounded-3 px-3 py-2"><span class="d-block text-muted fs-12 mb-1">Missing</span><strong class="fs-20">{{ $missingCount }}</strong></div>
                </div>
            </div>
        </div>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if (isset($errors) && $errors->any())
            <div class="alert alert-danger">{{ $errors->first() }}</div>
        @endif

        <div class="integration-toolbar bg-white border rounded-3 shadow-sm p-3 mb-3">
            <div class="row g-2 align-items-center">
                <div class="col-lg-5">
                    <div class="integration-search">
                        <i class="ti ti-search"></i>
                        <input type="search" class="form-control" id="integrationSearch"
                            placeholder="Search provider, feature, key or environment name">
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="d-flex justify-content-lg-end">
                        <div class="btn-group flex-wrap integration-filter-tabs" role="group" aria-label="Integration status filters">
                            <button type="button" class="btn integration-filter active" data-filter="all">All</button>
                            <button type="button" class="btn integration-filter" data-filter="attention">Needs Attention</button>
                            <button type="button" class="btn integration-filter" data-filter="active">Active Toggles</button>
                            <button type="button" class="btn integration-filter" data-filter="quiet">All Quiet</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if (user_can('settings.integrations'))
            <details class="integration-add-panel bg-white border rounded-3 p-3 mb-3">
                <summary class="d-flex align-items-center justify-content-between gap-3">
                    <span><i class="ti ti-plus me-1"></i>Add Integration Setting</span>
                    <span class="text-muted fs-12">Create a dynamic provider key without code changes</span>
                </summary>
                <form action="{{ route('settings.integrations.store') }}" method="POST" class="mt-3">
                    @csrf
                    <div class="row g-3">
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Provider Key</label>
                            <input type="text" name="provider_key" value="{{ old('provider_key') }}" class="form-control" placeholder="shiprocket">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Provider Name</label>
                            <input type="text" name="provider_name" value="{{ old('provider_name') }}" class="form-control" placeholder="Shiprocket">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Icon Class</label>
                            <input type="text" name="provider_icon" value="{{ old('provider_icon', 'ti ti-plug-connected') }}" class="form-control" placeholder="ti ti-plug-connected">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Setting Key</label>
                            <input type="text" name="setting_key" value="{{ old('setting_key') }}" class="form-control" placeholder="api_key">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Label</label>
                            <input type="text" name="label" value="{{ old('label') }}" class="form-control" placeholder="API Key">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Environment Key</label>
                            <input type="text" name="env_key" value="{{ old('env_key') }}" class="form-control" placeholder="SHIPROCKET_API_KEY">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Value</label>
                            <input type="text" name="value" value="{{ old('value') }}" class="form-control" placeholder="Leave blank if stored in .env">
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <label class="form-label">Description</label>
                            <input type="text" name="provider_description" value="{{ old('provider_description') }}" class="form-control" placeholder="Provider purpose">
                        </div>
                        <div class="col-md-6 d-flex align-items-center gap-4">
                            <input type="hidden" name="is_required" value="0">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_required" value="1" id="integrationSettingRequired" {{ old('is_required', '1') ? 'checked' : '' }}>
                                <label class="form-check-label" for="integrationSettingRequired">Required</label>
                            </div>
                            <input type="hidden" name="is_secret" value="0">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_secret" value="1" id="integrationSettingSecret" {{ old('is_secret') ? 'checked' : '' }}>
                                <label class="form-check-label" for="integrationSettingSecret">Secret</label>
                            </div>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-1">
                                <i class="ti ti-plus"></i>Add Setting
                            </button>
                        </div>
                    </div>
                </form>
            </details>
        @endif

        <div class="row g-3" id="integrationGrid">
            @forelse ($providers as $provider)
                @php
                    $enabledToggles = $provider['toggles']->where('enabled', true)->count();
                    $toggleTotal = $provider['toggles']->count();
                    $completion = $provider['total_count'] > 0 ? (int) round(($provider['configured_count'] / max(1, $provider['total_count'])) * 100) : 100;
                    $searchText = collect([
                        $provider['name'],
                        $provider['description'],
                        $provider['key'],
                        ...$provider['toggles']->flatMap(fn ($toggle) => [$toggle['label'], $toggle['description'], $toggle['key']])->all(),
                        ...$provider['choices']->flatMap(fn ($choice) => [$choice['label'], $choice['description'], $choice['key'], $choice['value']])->all(),
                        ...$provider['values']->flatMap(fn ($value) => [$value['label'], $value['description'], $value['key'], $value['value']])->all(),
                        ...$provider['keys']->flatMap(fn ($setting) => [$setting['label'], $setting['env'], $setting['key']])->all(),
                    ])->filter()->implode(' ');
                @endphp
                <div class="col-xxl-4 col-xl-6 integration-provider-wrap"
                    data-provider-card
                    data-search="{{ str($searchText)->lower() }}"
                    data-missing="{{ $provider['missing_required_count'] }}"
                    data-enabled="{{ $enabledToggles }}">
                    <section class="integration-provider card border shadow-sm h-100 overflow-hidden">
                        <div class="card-header bg-white p-3">
                            <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                                <div class="d-flex align-items-start gap-3">
                                    <span class="provider-icon d-inline-flex align-items-center justify-content-center rounded-3"><i class="{{ $provider['icon'] }}"></i></span>
                                    <div>
                                        <h5 class="fw-bold mb-1">{{ $provider['name'] }}</h5>
                                        @if ($provider['description'])
                                            <p class="text-muted mb-0">{{ $provider['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                                <span class="badge rounded-pill {{ $provider['status'] === 'ready' ? 'badge-soft-success' : 'badge-soft-warning' }}">
                                    {{ $provider['status'] === 'ready' ? 'Ready' : $provider['missing_required_count'].' Missing' }}
                                </span>
                            </div>
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <span class="text-muted fs-12">Credential readiness</span>
                                <span class="fw-semibold fs-12">{{ $completion }}%</span>
                            </div>
                            <div class="progress progress-sm">
                                <div class="progress-bar bg-success" role="progressbar" style="width: {{ $completion }}%" aria-valuenow="{{ $completion }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>

                        <div class="card-body d-flex flex-column gap-3 p-3">
                            <div>
                                <div class="section-title d-flex align-items-center justify-content-between">
                                    <span>Feature Gates</span>
                                    <span>{{ $enabledToggles }}/{{ $toggleTotal }} On</span>
                                </div>
                                @if ($provider['toggles']->isNotEmpty())
                                    @foreach ($provider['toggles'] as $toggle)
                                        <form action="{{ route('settings.integrations.toggle') }}" method="POST"
                                            class="toggle-tile d-flex align-items-center justify-content-between gap-3 border rounded-3 shadow-sm p-3 mb-2 {{ $toggle['enabled'] ? 'bg-success-transparent border-success border-opacity-25' : 'bg-white' }}"
                                            data-toggle-form>
                                            @csrf
                                            <input type="hidden" name="provider_key" value="{{ $provider['key'] }}">
                                            <input type="hidden" name="setting_key" value="{{ $toggle['key'] }}">
                                            <input type="hidden" name="enabled" value="0">
                                            <div>
                                                <div class="fw-semibold text-dark mb-1">{{ $toggle['label'] }}</div>
                                                @if ($toggle['description'])
                                                    <div class="text-muted">{{ $toggle['description'] }}</div>
                                                @endif
                                            </div>
                                            <div class="form-check form-check-lg form-switch d-flex align-items-center gap-2 m-0 ps-0">
                                                <input type="checkbox" name="enabled" value="1" class="form-check-input m-0"
                                                    id="toggle-{{ $provider['key'] }}-{{ $toggle['key'] }}"
                                                    @checked($toggle['enabled'])>
                                                <label class="form-check-label fw-semibold text-dark" for="toggle-{{ $provider['key'] }}-{{ $toggle['key'] }}">{{ $toggle['enabled'] ? 'On' : 'Off' }}</label>
                                            </div>
                                        </form>
                                    @endforeach
                                @else
                                    <div class="provider-empty bg-light border border-dashed rounded-3 text-muted text-center p-3">No feature gates are defined for this provider.</div>
                                @endif
                            </div>

                            @if ($provider['choices']->isNotEmpty())
                                <div>
                                    <div class="section-title d-flex align-items-center justify-content-between">
                                        <span>Delivery Choices</span>
                                        <span>{{ $provider['choices']->count() }} Set</span>
                                    </div>
                                    @foreach ($provider['choices'] as $choice)
                                        <form action="{{ route('settings.integrations.choice') }}" method="POST"
                                            class="toggle-tile d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-3 border rounded-3 shadow-sm p-3 mb-2 bg-white"
                                            data-choice-form>
                                            @csrf
                                            <input type="hidden" name="provider_key" value="{{ $provider['key'] }}">
                                            <input type="hidden" name="setting_key" value="{{ $choice['key'] }}">
                                            <div>
                                                <div class="fw-semibold text-dark mb-1">{{ $choice['label'] }}</div>
                                                @if ($choice['description'])
                                                    <div class="text-muted">{{ $choice['description'] }}</div>
                                                @endif
                                            </div>
                                            <select name="value" class="form-select w-auto fw-semibold">
                                                @foreach ($choice['options'] as $option)
                                                    <option value="{{ $option['value'] }}" @selected($choice['value'] === $option['value'])>
                                                        {{ $option['label'] }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </form>
                                    @endforeach
                                </div>
                            @endif

                            @if ($provider['values']->isNotEmpty())
                                <div>
                                    <div class="section-title d-flex align-items-center justify-content-between">
                                        <span>Commercial Values</span>
                                        <span>{{ $provider['values']->count() }} Set</span>
                                    </div>
                                    @foreach ($provider['values'] as $value)
                                        <form action="{{ route('settings.integrations.value') }}" method="POST"
                                            class="toggle-tile d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-3 border rounded-3 shadow-sm p-3 mb-2 bg-white"
                                            data-value-form>
                                            @csrf
                                            <input type="hidden" name="provider_key" value="{{ $provider['key'] }}">
                                            <input type="hidden" name="setting_key" value="{{ $value['key'] }}">
                                            <div>
                                                <div class="fw-semibold text-dark mb-1">{{ $value['label'] }}</div>
                                                @if ($value['description'])
                                                    <div class="text-muted">{{ $value['description'] }}</div>
                                                @endif
                                            </div>
                                            <div class="input-group input-group-sm" style="max-width: 150px;">
                                                <input type="{{ $value['type'] }}" name="value" class="form-control fw-semibold text-end"
                                                    value="{{ $value['value'] }}"
                                                    @if ($value['min'] !== null) min="{{ $value['min'] }}" @endif
                                                    @if ($value['max'] !== null) max="{{ $value['max'] }}" @endif
                                                    @if ($value['step'] !== null) step="{{ $value['step'] }}" @endif>
                                                @if ($value['suffix'])
                                                    <span class="input-group-text">{{ $value['suffix'] }}</span>
                                                @endif
                                            </div>
                                        </form>
                                    @endforeach
                                </div>
                            @endif

                            <div>
                                <div class="section-title d-flex align-items-center justify-content-between">
                                    <span>Credential Keys</span>
                                    <span>{{ $provider['configured_count'] }}/{{ $provider['total_count'] }} Set</span>
                                </div>
                                @forelse ($provider['keys'] as $setting)
                                    <div class="key-row d-flex flex-column flex-sm-row align-items-start align-items-sm-center justify-content-between gap-2 gap-sm-3 border-bottom py-2">
                                        <div>
                                            <div class="key-name">{{ $setting['label'] }}</div>
                                            <code class="key-env">{{ $setting['env'] }}</code>
                                            @if (! $setting['required'])
                                                <span class="badge rounded-pill text-bg-light text-muted ms-1">Optional</span>
                                            @endif
                                            @if ($setting['secret'])
                                                <span class="badge rounded-pill text-bg-light text-muted ms-1">Secret</span>
                                            @endif
                                        </div>
                                        <span class="badge rounded-pill {{ $setting['configured'] ? 'badge-soft-success' : 'badge-soft-warning' }}">
                                            {{ $setting['configured'] ? 'Set' : 'Missing' }}
                                        </span>
                                    </div>
                                @empty
                                    <div class="provider-empty bg-light border border-dashed rounded-3 text-muted text-center p-3">No credential keys configured.</div>
                                @endforelse
                            </div>
                        </div>
                    </section>
                </div>
            @empty
                <div class="col-12">
                    <div class="provider-empty bg-light border border-dashed rounded-3 text-muted text-center py-5">No integration providers configured.</div>
                </div>
            @endforelse
        </div>

        <div class="provider-empty bg-light border border-dashed rounded-3 text-muted text-center py-5 d-none" id="integrationNoResults">
            <h5 class="fw-bold mb-1">No integrations match this view</h5>
            <p class="mb-0">Adjust the search or choose another status filter.</p>
        </div>
    </div>
</div>

<script>
    $(function () {
        const $search = $('#integrationSearch');
        const $cards = $('[data-provider-card]');
        const $filters = $('.integration-filter');
        const $empty = $('#integrationNoResults');
        let activeFilter = 'all';

        function applyFilters() {
            const term = ($search.val() || '').trim().toLowerCase();
            let shown = 0;

            $cards.each(function () {
                const $card = $(this);
                const matchesSearch = !term || String($card.data('search') || '').includes(term);
                const missing = Number($card.data('missing') || 0);
                const enabled = Number($card.data('enabled') || 0);
                const matchesFilter = activeFilter === 'all'
                    || (activeFilter === 'attention' && missing > 0)
                    || (activeFilter === 'active' && enabled > 0)
                    || (activeFilter === 'quiet' && missing === 0);
                const visible = matchesSearch && matchesFilter;

                $card.toggleClass('d-none', !visible);
                if (visible) {
                    shown++;
                }
            });

            $empty.toggleClass('d-none', shown > 0);
        }

        $search.on('input', applyFilters);
        $filters.on('click', function () {
            $filters.removeClass('active');
            $(this).addClass('active');
            activeFilter = $(this).data('filter') || 'all';
            applyFilters();
        });

        $('[data-toggle-form] input[type="checkbox"]').on('change', function () {
            const $form = $(this).closest('form');
            $form.find('.form-check-label').text('Saving');
            $form.submit();
        });

        $('[data-choice-form] select').on('change', function () {
            $(this).closest('form').submit();
        });

        $('[data-value-form] input[name="value"]').on('change', function () {
            $(this).closest('form').submit();
        });
    });
</script>
