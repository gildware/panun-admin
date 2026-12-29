<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title')</title>

    <link rel="shortcut icon" href="{{asset('assets/installation/assets/img/favicon.svg')}}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="{{asset('assets/installation/assets/css/bootstrap.min.css')}}">
    <link rel="stylesheet" href="{{asset('assets/installation/assets/css/style.css')}}">
    <link rel="stylesheet" href="{{asset('assets/installation/assets/css/custom.css')}}">
    <link rel="stylesheet" href="{{asset('assets/admin-module/css/toastr.css')}}">
    <link rel="stylesheet" href="{{asset('assets/admin-module/plugins/select2/select2.min.css')}}"/>
    @include('adminmodule::layouts.partials._admin-ui-controls-assets')


    <style>
        .main-background-image {
            background-image: url('{{asset('assets/installation/assets/img/page-bg.png')}}')
        }
    </style>
</head>

<body>
<section class="w-100 min-vh-100 bg-img position-relative py-5 main-background-image">

    <div class="logo">
        <img src="{{asset('assets/installation/assets/img/favicon.svg')}}" alt="">
    </div>

    <div class="custom-container">
        @yield('content')

        <footer class="footer py-3 mt-4">
            <div class="d-flex flex-column flex-sm-row justify-content-between gap-2 align-items-center">
                <div class="footer-logo">
                    <img src="{{asset('assets/installation/assets/img/logo.svg')}}" alt="{{translate('image')}}">
                </div>
                <p class="copyright-text mb-0">© {{date("Y")}} | {{translate('All Rights Reserved')}}</p>
            </div>
        </footer>
    </div>
</section>

<script type="text/javascript">
    "use strict";

    $(".showLoder").on('click', function () {
        $('#loading').fadeIn();
    })
</script>

</body>

<script src="{{asset('assets/installation/assets/js/bootstrap.bundle.min.js')}}"></script>
<script src="{{asset('assets/admin-module/js/jquery-3.6.0.min.js')}}"></script>
<script src="{{asset('assets/admin-module/plugins/select2/select2.min.js')}}"></script>
<script src="{{asset('assets/installation/assets/js/script.js')}}"></script>
@include('adminmodule::layouts.partials._admin-ui-dialog')
@include('adminmodule::layouts.partials._admin-ui-controls-scripts')
<script>
    $(function () {
        $('.js-select').select2({ width: '100%', minimumResultsForSearch: 0 });
    });
</script>
<script src="{{asset('assets/admin-module/js/toastr.js')}}"></script>

{!! Toastr::message() !!}
<script>
    @if (isset($errors) && $errors->any())
    @foreach($errors->all() as $error)
    toastr.error('{{$error}}', Error, {
        CloseButton: true,
        ProgressBar: true
    });
    @endforeach
    @endif
</script>

</html>
