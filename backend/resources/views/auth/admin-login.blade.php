<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    @include('partials.web-app-head')
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>SafeLab Sentinel - Admin Login</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="apple-login-page">
    <main class="apple-login-shell">
        <section class="apple-login-card" aria-label="Administrator sign in">
            <header class="apple-login-brand">
                <span class="apple-login-mark">S</span>
                <h1>Admin Portal</h1>
                <p>Sign in to manage SafeLab operations</p>
            </header>

            @if (session('status'))
                <p class="apple-login-status" role="status"><i data-lucide="circle-check"></i><span>{{ session('status') }}</span></p>
            @endif

            <form method="POST" action="{{ route('admin.login.store') }}" class="apple-login-form">
                @csrf
                <label for="email">Email Address
                    <span class="apple-login-input"><i data-lucide="mail"></i><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="admin@safelab.com" required autofocus></span>
                </label>
                <label for="password">Password
                    <span class="apple-login-input apple-password-input"><i data-lucide="lock-keyhole"></i><input id="password" name="password" type="password" autocomplete="current-password" required><button id="togglePassword" type="button" aria-label="Show password"><i data-lucide="eye"></i></button></span>
                </label>
                @error('email')<p class="apple-login-error">{{ $message }}</p>@enderror
                <a class="apple-forgot-password" href="{{ route('password.request') }}" data-forgot-password>Forgot your password?</a>
                <label class="apple-login-remember"><input id="remember" name="remember" type="checkbox" value="1" @checked(old('remember'))><span>Keep me signed in on this device</span></label>
                <button type="submit" class="apple-login-submit">Log In <i data-lucide="arrow-right"></i></button>
            </form>
            <a class="apple-login-link" href="{{ route('access-request.create') }}" data-request-access>No account yet? Request access</a>
        </section>
        <footer class="apple-login-footer">Authorized personnel only. Contact system support for account assistance.</footer>
    </main>

    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        // A phone belongs to one person, so it starts ticked there; a lab computer may be shared.
        if (window.matchMedia('(pointer: coarse)').matches) document.querySelector('#remember').checked = true;

        togglePassword.addEventListener('click', () => {
            const isHidden = password.type === 'password';
            password.type = isHidden ? 'text' : 'password';
            togglePassword.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    </script>
</body>
</html>
