@extends('adminmodule::layouts.new-master')

@section('title', translate('Finish_this_call'))

@section('content')
    <div class="main-content">
        <div class="container-fluid">
            <p class="text-muted mb-0">{{ translate('Finish_this_call_before_continuing') }}</p>
        </div>
    </div>
@endsection
