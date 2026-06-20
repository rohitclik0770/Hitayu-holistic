@props([
    'label',
    'value',
    'icon' => 'ti ti-chart-bar',
    'color' => 'primary',
])

<div class="col-xl-3 col-sm-6 col-12 d-flex">
    <div class="dash-widget w-100">
        <div class="dash-widgetimg">
            <span class="bg-{{ $color }} text-white"><i class="{{ $icon }} fs-24"></i></span>
        </div>
        <div class="dash-widgetcontent">
            <h5>{{ is_numeric($value) ? number_format((float) $value, is_float($value) ? 2 : 0) : $value }}</h5>
            <h6>{{ $label }}</h6>
        </div>
    </div>
</div>
