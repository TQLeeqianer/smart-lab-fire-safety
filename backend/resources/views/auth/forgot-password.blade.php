<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>Forgot your SafeLab password?</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="apple-login-page">
    <main class="apple-login-shell">
        <section class="apple-login-card" aria-label="Forgot password">
            <header class="apple-login-brand">
                <span class="apple-login-mark"><i data-lucide="key-round"></i></span>
                <h1>Forgot your password?</h1>
                <p>Enter the email you sign in with. We will email you a link to choose a new password.</p>
            </header>

            @if (session('status'))
                <p class="apple-login-status" role="status" data-reset-status><i data-lucide="circle-check"></i><span>{{ session('status') }}</span></p>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="apple-login-form">
                @csrf
                <label for="email">Email Address
                    <span class="apple-login-input"><i data-lucide="mail"></i><input id="email" name="email" type="email" value="{{ old('email', request('email')) }}" autocomplete="email" placeholder="you@safelab.com" required autofocus></span>
                    @error('email')<small class="apple-login-error">{{ $message }}</small>@enderror
                </label>
                <button type="submit" class="apple-login-submit">Email me a link <i data-lucide="arrow-right"></i></button>
            </form>
            <a class="apple-login-link" href="{{ route('admin.login') }}">Back to sign in</a>
        </section>
        <footer class="apple-login-footer">Works for the admin website and the SafeLab Monitor app. No email? Ask your SafeLab administrator to send you a link from People &amp; access.</footer>
    </main>
</body>
</html>
