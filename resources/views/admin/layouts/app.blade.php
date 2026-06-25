@include('layout.partials.header')

<div class="page-wrapper">
    <div class="content">
        <div class="page-header">
            <div class="add-item d-flex">
                <div class="page-title">
                    <h4 class="fw-bold">@yield('page-title', 'Hitayu Holistic')</h4>
                    <h6>@yield('page-subtitle', 'Complete Shopify to delivery lifecycle')</h6>
                </div>
            </div>
            <div class="page-btn d-flex gap-2 flex-wrap">
                @yield('page-actions')
            </div>
        </div>

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb mb-0">
                {{-- <li class="breadcrumb-item"><a href="{{ route('erp.dashboard') }}">ERP</a></li> --}}
                <li class="breadcrumb-item active" aria-current="page">@yield('page-title', 'Dashboard')</li>
            </ol>
        </nav>

        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger">
                {{ $errors->first() }}
            </div>
        @endif

        @yield('content')
    </div>
</div>

@yield('modals')

@include('layout.partials.footer')
