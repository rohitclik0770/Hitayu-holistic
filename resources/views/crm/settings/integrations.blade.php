@extends('layout.main')

@section('main-section')
    @push('title')
        <title>Integration Settings</title>
    @endpush

    @include('crm.settings.partials.integration-console', ['providers' => $providers])
@endsection
