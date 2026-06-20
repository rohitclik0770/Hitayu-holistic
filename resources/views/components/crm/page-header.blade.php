<div class="page-header">
    <div class="add-item d-flex">
        <div class="page-title">
            <h4 class="fw-bold">{{ $title }}</h4>
            @if (! empty($subtitle))
                <h6>{{ $subtitle }}</h6>
            @endif
        </div>
    </div>

    @if (isset($actions))
        <div class="page-btn">
            {{ $actions }}
        </div>
    @endif
</div>
