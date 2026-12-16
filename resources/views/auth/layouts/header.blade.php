<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- CSRF Token -->
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="base-url" content="{{ config('app.url') }}">

    <title>{{ $pageTitle ?? config('app.name', 'Metag') }}</title>

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <script>
        window.trans = @json((object) \App\Helpers\InterfaceTranslations::all(app()->getLocale()));
    </script>

    
    @stack('styles')
    
    <style>
        @yield('pagespecificcss')
    </style>
</head>
