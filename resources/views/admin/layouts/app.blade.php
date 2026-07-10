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

        @yield('content')
    </div>
</div>

@yield('modals')

@include('layout.partials.footer')
