@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Integration Settings</title>
    @endpush

    <div class="page-wrapper">
        <div class="content">
            <div class="page-header">
                <div class="add-item d-flex">
                    <div class="page-title">
                        <h4 class="fw-bold">Integration Settings</h4>
                        <h6>Environment keys required for Shopify, Shiprocket, WhatsApp, SMS, payment and IVR.</h6>
                    </div>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if (isset($errors) && $errors->any())
                <div class="alert alert-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            @if (user_can('settings.integrations'))
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="mb-0">Add Integration Setting</h5>
                </div>
                <div class="card-body">
                    <form action="{{ route('settings.integrations.store') }}" method="POST">
                        @csrf
                        <div class="row g-3">
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Provider Key</label>
                                <input type="text" name="provider_key" value="{{ old('provider_key') }}"
                                    class="form-control" placeholder="shiprocket">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Provider Name</label>
                                <input type="text" name="provider_name" value="{{ old('provider_name') }}"
                                    class="form-control" placeholder="Shiprocket">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Icon Class</label>
                                <input type="text" name="provider_icon" value="{{ old('provider_icon', 'ti ti-plug-connected') }}"
                                    class="form-control" placeholder="ti ti-plug-connected">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Setting Key</label>
                                <input type="text" name="setting_key" value="{{ old('setting_key') }}"
                                    class="form-control" placeholder="api_key">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Label</label>
                                <input type="text" name="label" value="{{ old('label') }}"
                                    class="form-control" placeholder="API Key">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Environment Key</label>
                                <input type="text" name="env_key" value="{{ old('env_key') }}"
                                    class="form-control" placeholder="SHIPROCKET_API_KEY">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Value</label>
                                <input type="text" name="value" value="{{ old('value') }}"
                                    class="form-control" placeholder="Leave blank if stored in .env">
                            </div>
                            <div class="col-lg-3 col-md-6">
                                <label class="form-label">Description</label>
                                <input type="text" name="provider_description" value="{{ old('provider_description') }}"
                                    class="form-control" placeholder="Provider purpose">
                            </div>
                            <div class="col-md-6 d-flex align-items-center gap-4">
                                <input type="hidden" name="is_required" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_required" value="1"
                                        id="integrationSettingRequired" {{ old('is_required', '1') ? 'checked' : '' }}>
                                    <label class="form-check-label" for="integrationSettingRequired">Required</label>
                                </div>
                                <input type="hidden" name="is_secret" value="0">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="is_secret" value="1"
                                        id="integrationSettingSecret" {{ old('is_secret') ? 'checked' : '' }}>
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
                </div>
            </div>
            @endif

            <div class="row g-3">
                @forelse ($providers as $provider)
                    <div class="col-xl-4 col-md-6">
                        <div class="card h-100">
                            <div class="card-header d-flex align-items-start justify-content-between gap-3">
                                <div class="d-flex align-items-start gap-2">
                                    <span class="avatar avatar-sm bg-light text-dark">
                                        <i class="{{ $provider['icon'] }}"></i>
                                    </span>
                                    <div>
                                        <h5 class="mb-1">{{ $provider['name'] }}</h5>
                                        @if ($provider['description'])
                                            <p class="text-muted mb-0 fs-12">{{ $provider['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                                @if ($provider['status'] === 'ready')
                                    <span class="badge bg-success-transparent text-success">Ready</span>
                                @else
                                    <span class="badge bg-warning-transparent text-warning">
                                        {{ $provider['missing_required_count'] }} Missing
                                    </span>
                                @endif
                            </div>
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <span class="text-muted fs-12">Configured keys</span>
                                    <span class="fw-semibold">{{ $provider['configured_count'] }}/{{ $provider['total_count'] }}</span>
                                </div>

                                @foreach ($provider['keys'] as $setting)
                                    <div class="d-flex align-items-center justify-content-between border-bottom py-2">
                                        <div>
                                            <p class="mb-0 fw-semibold">{{ $setting['label'] }}</p>
                                            <code>{{ $setting['env'] }}</code>
                                            @if (! $setting['required'])
                                                <span class="badge bg-light text-muted ms-1">Optional</span>
                                            @endif
                                            @if ($setting['secret'])
                                                <span class="badge bg-light text-muted ms-1">Secret</span>
                                            @endif
                                        </div>
                                        <span class="badge {{ $setting['configured'] ? 'bg-success-transparent text-success' : 'bg-warning-transparent text-warning' }}">
                                            {{ $setting['configured'] ? 'Set' : 'Missing' }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12">
                        <div class="card">
                            <div class="card-body text-center text-muted py-5">
                                No integration providers configured.
                            </div>
                        </div>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
@endsection
