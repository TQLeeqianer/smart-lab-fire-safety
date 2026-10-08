<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'SafeLab Sentinel' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="apple-admin-body">
    <aside class="apple-sidebar" id="appleSidebar">
        <a wire:navigate class="apple-sidebar-brand" href="{{ route('admin.dashboard') }}">
            <span class="apple-brand-mark">S</span>
            <span><strong>SafeLab Sentinel</strong><small>Safety Operations Portal</small></span>
        </a>

        <nav class="apple-sidebar-nav" aria-label="Admin navigation">
            @php($adminUser = auth()->user())
            <span class="apple-sidebar-nav-label">OVERVIEW</span>
            <a wire:navigate class="{{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}" href="{{ route('admin.dashboard') }}"><i data-lucide="layout-dashboard"></i><span>Dashboard</span></a>

            @if($adminUser->hasPermission('alert.view') || $adminUser->hasPermission('roster.manage'))
                <span class="apple-sidebar-nav-label">RESPONSE</span>
                @if($adminUser->hasPermission('alert.view'))<a wire:navigate class="{{ request()->routeIs('admin.alerts') ? 'is-active' : '' }}" href="{{ route('admin.alerts') }}"><i data-lucide="bell-ring"></i><span>Alerts</span></a>@endif
                @if($adminUser->hasPermission('roster.manage'))<a wire:navigate class="{{ request()->routeIs('admin.duty-roster') ? 'is-active' : '' }}" href="{{ route('admin.duty-roster') }}"><i data-lucide="contact-round"></i><span>Duty Roster</span></a>@endif
            @endif

            @if($adminUser->hasPermission('sensor.manage') || $adminUser->hasPermission('asset.manage'))
                <span class="apple-sidebar-nav-label">MONITORING</span>
                @if($adminUser->hasPermission('sensor.manage'))<a wire:navigate class="{{ request()->routeIs('admin.sensor-nodes') ? 'is-active' : '' }}" href="{{ route('admin.sensor-nodes') }}"><i data-lucide="radio-tower"></i><span>Sensor Nodes</span></a>@endif
                @if($adminUser->hasPermission('asset.manage'))<a wire:navigate class="{{ request()->routeIs('admin.assets') ? 'is-active' : '' }}" href="{{ route('admin.assets') }}"><i data-lucide="package"></i><span>Assets</span></a>@endif
            @endif

            @if($adminUser->hasPermission('user.manage'))
                <span class="apple-sidebar-nav-label">PEOPLE</span>
                <a wire:navigate class="{{ request()->routeIs('admin.users') ? 'is-active' : '' }}" href="{{ route('admin.users') }}"><i data-lucide="users-round"></i><span>Users &amp; Roles</span></a>
                <a wire:navigate class="{{ request()->routeIs('admin.access-requests') ? 'is-active' : '' }}" href="{{ route('admin.access-requests') }}"><i data-lucide="user-check"></i><span>Access Requests</span></a>
            @endif

            @if($adminUser->hasPermission('audit.view') || $adminUser->hasPermission('report.export'))
                <span class="apple-sidebar-nav-label">GOVERNANCE</span>
                @if($adminUser->hasPermission('audit.view'))<a wire:navigate class="{{ request()->routeIs('admin.notification-logs') ? 'is-active' : '' }}" href="{{ route('admin.notification-logs') }}"><i data-lucide="history"></i><span>Logs</span></a>@endif
                @if($adminUser->hasPermission('report.export'))<a wire:navigate class="{{ request()->routeIs('admin.reports') ? 'is-active' : '' }}" href="{{ route('admin.reports') }}"><i data-lucide="chart-no-axes-column"></i><span>Reports</span></a>@endif
            @endif

            @if($adminUser->hasPermission('settings.manage') || $adminUser->hasPermission('sensor.manage'))
                <span class="apple-sidebar-nav-label">SYSTEM</span>
                @if($adminUser->hasPermission('settings.manage'))<a wire:navigate class="{{ request()->routeIs('admin.operations') ? 'is-active' : '' }}" href="{{ route('admin.operations') }}"><i data-lucide="panels-top-left"></i><span>Operations</span></a>@endif
                @if($adminUser->hasPermission('settings.manage'))<a wire:navigate class="{{ request()->routeIs('admin.settings') ? 'is-active' : '' }}" href="{{ route('admin.settings') }}"><i data-lucide="settings"></i><span>Settings</span></a>@endif
                @if($adminUser->hasPermission('sensor.manage'))<a wire:navigate class="{{ request()->routeIs('admin.demo-simulator') ? 'is-active' : '' }}" href="{{ route('admin.demo-simulator') }}"><i data-lucide="flask-conical"></i><span>Demo Simulator</span></a>@endif
            @endif
        </nav>

        <div class="apple-sidebar-footer">
            <a wire:navigate class="{{ request()->routeIs('admin.profile') ? 'is-active' : '' }}" href="{{ route('admin.profile') }}"><i data-lucide="circle-user-round"></i><span>Admin Profile</span></a>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit"><i data-lucide="log-out"></i><span>Logout</span></button>
            </form>
        </div>
    </aside>

    <div class="apple-admin-main">
        <header class="apple-topbar">
            <button id="appleMenuToggle" class="apple-mobile-menu" type="button" aria-label="Open navigation" aria-expanded="false"><i data-lucide="menu"></i></button>
            <span class="apple-topbar-status"><i data-lucide="shield-check"></i><span>Safety Operations Portal</span></span>
            <div class="apple-topbar-actions">
                <button type="button" aria-label="Refresh page" onclick="window.location.reload()"><i data-lucide="refresh-cw"></i></button>
                @if(auth()->user()->hasPermission('alert.view'))<a wire:navigate href="{{ route('admin.alerts') }}" aria-label="Alerts"><i data-lucide="bell"></i></a>@endif
                <a wire:navigate class="apple-avatar" href="{{ route('admin.profile') }}" aria-label="Open admin profile">{{ strtoupper(mb_substr(auth()->user()->full_name ?: auth()->user()->name, 0, 1)) }}</a>
            </div>
        </header>
        <main class="apple-admin-content">@yield('content')</main>
    </div>
    @livewireScripts
</body>
</html>
