<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'SafeLab Sentinel' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="safelab-presentation-body">
    <a class="safelab-skip-link" href="#presentation-content">Skip to the room map</a>
    <main id="presentation-content">@yield('content')</main>
    @livewireScripts
</body>
</html>
