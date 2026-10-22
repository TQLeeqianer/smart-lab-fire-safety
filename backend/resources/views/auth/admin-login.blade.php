<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>try { const theme = localStorage.getItem('smartlab.theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}</script>
    <title>SafeLab Sentinel - Admin Login</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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

            <form method="POST" action="{{ route('admin.login.store') }}" class="apple-login-form">
                @csrf
                <label for="email">Email Address
                    <span class="apple-login-input"><i data-lucide="mail"></i><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="admin@safelab.com" required autofocus></span>
                </label>
                <label for="password">Password
                    <span class="apple-login-input apple-password-input"><i data-lucide="lock-keyhole"></i><input id="password" name="password" type="password" autocomplete="current-password" required><button id="togglePassword" type="button" aria-label="Show password"><i data-lucide="eye"></i></button></span>
                </label>
                @error('email')<p class="apple-login-error">{{ $message }}</p>@enderror
                <a class="apple-forgot-password" href="mailto:support@safelab.test">Forgot your password?</a>
                <button type="submit" class="apple-login-submit">Log In <i data-lucide="arrow-right"></i></button>
            </form>
        </section>
        <footer class="apple-login-footer">Authorized personnel only. Contact system support for account assistance.</footer>
    </main>

    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');

        togglePassword.addEventListener('click', () => {
            const isHidden = password.type === 'password';
            password.type = isHidden ? 'text' : 'password';
            togglePassword.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        });
    </script>
</body>
</html>
