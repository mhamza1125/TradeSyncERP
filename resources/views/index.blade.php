<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta http-equiv="x-ua-compatible" content="IE=edge" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="description" content="" />
    <meta name="keyword" content="" />
    <meta name="author" content="flexilecode" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <!--! BEGIN: Apps Title-->
    <title>@yield('title', 'TradeSyncERP')</title>
    <!--! END: Apps Title-->
    <!--! BEGIN: Favicon-->
    <link rel="shortcut icon" type="image/x-icon" href="{{ asset('assets/images/favicon.ico') }}" />
    <!--! END: Favicon-->
    <!--! BEGIN: Bootstrap CSS-->
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/css/bootstrap.min.css') }}" />
    <!--! END: Bootstrap CSS-->
    <!--! BEGIN: Vendors CSS-->
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendors/css/vendors.min.css') }}" />
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendors/css/daterangepicker.min.css') }}" />
    <!--! END: Vendors CSS-->
    <!--! BEGIN: Custom CSS-->
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/css/theme.min.css') }}" />
    <!--! END: Custom CSS-->
    <!--! BEGIN: Searchable selects (Tom Select) — see public/assets/js/searchable-select.js -->
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/vendor/tom-select/tom-select.bootstrap5.min.css') }}" />
    <style>
        /* Dropdowns render in <body>; keep them above the sticky header and modals */
        body > .ts-dropdown { z-index: 1060; }
        td .ts-wrapper { min-width: 10rem; }
        /* Match the theme's form field padding so selects line up with inputs */
        .ts-wrapper.form-select.single .ts-control { padding-top: 12px; padding-bottom: 12px; padding-left: 15px; flex-wrap: nowrap; }
        .ts-wrapper.single .ts-control > .item { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        /* While searching a single select, show its current value only as the placeholder */
        .ts-wrapper.single.ts-clean-search .ts-control > .item { display: none; }
    </style>
    <!--! END: Searchable selects -->
    <!--! Brand layer: design tokens + components (docs/DESIGN.md). Must load last. -->
    <link rel="stylesheet" type="text/css" href="{{ asset('assets/css/brand.css') }}?v={{ @filemtime(public_path('assets/css/brand.css')) }}" />
    @stack('styles')
</head>

<body>
    <a href="#main-content" class="ts-skip-link">Skip to main content</a>
    <!--! ================================================================ !-->
    <!--! [Start] Navigation Menu !-->
    <!--! ================================================================ !-->
    @include('partials.sidebar')
    <!--! ================================================================ !-->
    <!--! [End] Navigation Menu !-->
    <!--! ================================================================ !-->

    {{-- Header --}}
    @include('partials.header')
    <!--! ================================================================ !-->
    <!--! [Start] Main Content !-->
    <!--! ================================================================ !-->
    <main class="nxl-container ts-dense" id="main-content" tabindex="-1">
        @yield('content')
    </main>
    <!--! ================================================================ !-->
    <!--! [End] Main Content !-->
    <!--! ================================================================ !-->

    @stack('modals')

    <!--! ================================================================ !-->
    <!--! [Start] Theme Customizer !-->
    <!--! ================================================================ !-->
    @include('partials.theme-customizer')
    <!--! ================================================================ !-->
    <!--! [End] Theme Customizer !-->
    <!--! ================================================================ !-->

    <!--! ================================================================ !-->
    <!--! Footer Scripts !-->
    <!--! ================================================================ !-->
    @include('partials.footer')
</body>

</html>
