@props(['filters' => []])

<div class="card">
    <div class="card-header">
        <div class="row g-3 align-items-end">
            @foreach ($filters as $filter)
                <div class="col-lg-3 col-md-6">
                    <label class="form-label">{{ $filter }}</label>
                    <input type="text" class="form-control" placeholder="{{ $filter }}">
                </div>
            @endforeach
            <div class="col-lg-3 col-md-6 d-flex gap-2">
                <button type="button" class="btn btn-primary w-100"><i class="ti ti-filter me-1"></i>Filter</button>
                <button type="button" class="btn btn-outline-secondary w-100">Reset</button>
            </div>
        </div>
    </div>
</div>
