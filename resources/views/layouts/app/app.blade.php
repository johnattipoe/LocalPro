<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <link rel="icon" type="image/png" href="{{ asset('logo/localpro-mark.png') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name').' — '.config('platform.service_region', 'Volta Region, Ghana'))</title>
    @vite(['resources/css/app.css', 'resources/ts/app/app.ts'])
</head>
<body class="public-site">
    @if(session('auth_success'))
        @include('components.success-toast.success-toast', ['title' => 'Welcome to LocalPro', 'message' => session('auth_success')])
    @endif
    @yield('content')
</body>
</html>
