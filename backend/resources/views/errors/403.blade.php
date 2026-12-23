@php
    // A dead end is worst in the home-screen app, which has no back button: always offer the way to the person's own page.
    $user = auth()->user();
    $language = \App\Support\SafetyLanguage::for($user, request()->header('Accept-Language'));
    $home = $user?->user_status === 'Active' && $user->hasPermission('admin.access') ? route($user->adminHomeRoute()) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    @include('partials.web-app-head')
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>{{ __('access.title', [], $language) }} | SafeLab Sentinel</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Kept here so this page needs no asset rebuild. --}}
    <style>
        .no-access .apple-login-brand { margin-bottom: 28px; }
        .no-access .apple-login-brand p { font-size: 15px; line-height: 22px; }
        .no-access .apple-login-form { gap: 4px; }
        .no-access__switch { width: 100%; margin-top: 12px; padding: 10px; border: 0; background: transparent; font-family: inherit; cursor: pointer; }
    </style>
</head>
<body class="apple-login-page">
    <main class="apple-login-shell">
        <section class="apple-login-card no-access" aria-labelledby="no-access-title">
            <header class="apple-login-brand">
                <span class="apple-login-mark">S</span>
                <h1 id="no-access-title">{{ __('access.title', [], $language) }}</h1>
                <p>{{ __($user ? 'access.signed_in' : 'access.signed_out', [], $language) }}</p>
            </header>

            <div class="apple-login-form">
                @if ($home)
                    <a class="apple-login-submit" href="{{ $home }}" target="_top">{{ __('access.home', [], $language) }} <i data-lucide="arrow-right"></i></a>
                @endif
                @if ($user)
                    <form method="POST" action="{{ route('admin.logout') }}" target="_top">
                        @csrf
                        <button type="submit" class="apple-login-link no-access__switch">{{ __('access.switch', [], $language) }}</button>
                    </form>
                @else
                    <a class="apple-login-submit" href="{{ route('admin.login') }}" target="_top">{{ __('access.sign_in', [], $language) }} <i data-lucide="arrow-right"></i></a>
                @endif
            </div>
        </section>
    </main>
</body>
</html>
