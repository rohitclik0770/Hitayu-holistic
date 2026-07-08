@extends('admin.layouts.app')

@section('page-title', 'IVR Call details')
@section('page-subtitle', '')

@section('content')
    <div class="card border-0 shadow-sm">
        <div class="card-body">
            {!! view('admin.ivr.partials.call-detail', ['call' => $call])->render() !!}
        </div>
    </div>
@endsection
