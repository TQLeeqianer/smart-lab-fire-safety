<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    @include('partials.web-app-head')
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>{{ $title ?? 'SafeLab Sentinel' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="apple-admin-body">
    <aside class="apple-sidebar" id="appleSidebar">
        <a wire:navigate class="apple-sidebar-brand" href="{{ route(auth()->user()->adminHomeRoute()) }}">
            <span class="apple-brand-mark">S</span>
            <span><strong>SafeLab Sentinel</strong><small>Safety Operations Portal</small></span>
        </a>
        <button class="apple-sidebar-close" type="button" data-sidebar-close aria-label="Close navigation"><i data-lucide="x"></i></button>

        <nav class="apple-sidebar-nav" aria-label="Admin navigation">
            @php($navGroups = \App\Support\AdminNavigation::for(auth()->user(), request()))
            @foreach($navGroups as $navGroup)
                @if($navGroup['more'] ?? false)
                    {{-- Pages outside the main line: kept, but folded away until asked for. --}}
                    <details @if($navGroup['open']) open @endif>
                        <summary class="apple-sidebar-nav-label" style="cursor: pointer;">{{ $navGroup['label'] }} · {{ count($navGroup['items']) }}@if($navGroup['badge'] > 0 && ! $navGroup['open']) <b class="apple-sidebar-badge" aria-label="{{ $navGroup['badge'] }} waiting">{{ $navGroup['badge'] }}</b>@endif</summary>
                        <div style="display: grid; gap: 2px;">
                            @foreach($navGroup['items'] as $navItem)
                                <a wire:navigate class="{{ $navItem['active'] ? 'is-active' : '' }}" href="{{ $navItem['url'] }}" data-nav-url="{{ $navItem['url'] }}" @if($navItem['active']) aria-current="page" @endif><i data-lucide="{{ $navItem['icon'] }}"></i><span>{{ $navItem['label'] }}</span>@if($navItem['badge'] > 0)<b class="apple-sidebar-badge" aria-label="{{ $navItem['badge'] }} waiting">{{ $navItem['badge'] }}</b>@endif</a>
                            @endforeach
                        </div>
                    </details>
                @else
                    <span class="apple-sidebar-nav-label">{{ $navGroup['label'] }}</span>
                    @foreach($navGroup['items'] as $navItem)
                        <a wire:navigate class="{{ $navItem['active'] ? 'is-active' : '' }}" href="{{ $navItem['url'] }}" data-nav-url="{{ $navItem['url'] }}" @if($navItem['active']) aria-current="page" @endif><i data-lucide="{{ $navItem['icon'] }}"></i><span>{{ $navItem['label'] }}</span>@if($navItem['badge'] > 0)<b class="apple-sidebar-badge" aria-label="{{ $navItem['badge'] }} waiting">{{ $navItem['badge'] }}</b>@endif</a>
                    @endforeach
                @endif
            @endforeach
        </nav>

        <div class="apple-sidebar-footer">
            <a wire:navigate class="apple-sidebar-account {{ request()->routeIs('admin.profile') ? 'is-active' : '' }}" href="{{ route('admin.profile') }}" title="Admin Profile">
                <span class="apple-sidebar-account-avatar">{{ strtoupper(mb_substr(auth()->user()->full_name ?: auth()->user()->name, 0, 1)) }}</span>
                <span><strong>{{ auth()->user()->full_name ?: auth()->user()->name }}</strong><small>{{ auth()->user()->role?->role_name ?? 'Administrator' }}</small></span>
            </a>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit" class="apple-sidebar-logout" aria-label="Logout" title="Logout"><i data-lucide="log-out"></i></button>
            </form>
        </div>
    </aside>
    {{-- Phone only: the open menu covers the button that opened it, so a tap beside the menu closes it. --}}
    <button class="apple-sidebar-backdrop" type="button" data-sidebar-close aria-label="Close navigation" tabindex="-1"></button>

    <div class="apple-admin-main">
        <header class="apple-topbar">
            <button id="appleMenuToggle" class="apple-mobile-menu" type="button" aria-label="Open navigation" aria-expanded="false"><i data-lucide="menu"></i></button>
            {{-- Where you are: the menu group and the page, like the menu on the left. --}}
            @php($crumbGroup = collect($navGroups)->first(fn (array $group) => collect($group['items'])->contains('active', true)))
            @php($crumbItem = $crumbGroup ? collect($crumbGroup['items'])->firstWhere('active', true) : null)
            <span class="apple-topbar-status"><i data-lucide="shield-check"></i>@if($crumbItem)<span class="apple-topbar-crumb">{{ $crumbGroup['label'] }}</span><i data-lucide="chevron-right" class="apple-topbar-crumb-sep" aria-hidden="true"></i><span>{{ $crumbItem['label'] }}</span>@else<span>Safety Operations Portal</span>@endif</span>
            <button type="button" class="apple-search-trigger" data-search-open aria-label="Search (Ctrl+K)" title="Search (Ctrl+K)" data-help="global-search"><i data-lucide="search"></i><span>Search</span><kbd>Ctrl K</kbd></button>
            <div class="apple-topbar-actions">
                @php($helpTopic = \App\Support\HelpGuide::topicFor(auth()->user(), request()))
                <a href="{{ route('admin.help').($helpTopic ? '#'.$helpTopic : '') }}" class="apple-help-button" aria-label="Help for this page" title="Help for this page" data-help="help-button"><i data-lucide="circle-help"></i></a>
                <button type="button" class="apple-voice-toggle" data-voice-toggle aria-pressed="true" aria-label="Turn off spoken alerts" title="Turn off spoken alerts" data-help="voice-toggle"><i data-lucide="volume-2" class="apple-voice-icon-on"></i><i data-lucide="volume-x" class="apple-voice-icon-off"></i></button>
                <button type="button" aria-label="Refresh page" onclick="window.location.reload()"><i data-lucide="refresh-cw"></i></button>
                <button type="button" class="apple-theme-toggle" data-theme-toggle aria-label="Switch to dark mode" title="Switch to dark mode"><i data-lucide="moon" class="apple-theme-icon-dark"></i><i data-lucide="sun" class="apple-theme-icon-light"></i></button>
                @if(auth()->user()->hasPermission('alert.view'))<a wire:navigate href="{{ route('admin.alerts') }}" aria-label="Alerts"><i data-lucide="bell"></i></a>@endif
                <a wire:navigate class="apple-avatar" href="{{ route('admin.profile') }}" aria-label="Open admin profile">{{ strtoupper(mb_substr(auth()->user()->full_name ?: auth()->user()->name, 0, 1)) }}</a>
            </div>
        </header>
        <main class="apple-admin-content">@yield('content')</main>
    </div>
    @if(auth()->user()->hasPermission('safety.respond'))
        <livewire:admin.fire-alarm-bar />
    @endif
    @if(auth()->user()->hasPermission('alert.view'))
        @persist('alert-watch')<livewire:admin.alert-watch />@endpersist
    @endif
    @livewireScripts
</body>
</html>
