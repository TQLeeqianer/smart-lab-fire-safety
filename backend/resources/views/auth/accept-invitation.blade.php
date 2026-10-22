<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>try { const theme = localStorage.getItem('smartlab.theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}</script>
    <title>Activate your SafeLab account</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="apple-login-page apple-activation-page">
    <main class="apple-login-shell apple-activation-shell">
        <section class="apple-login-card apple-activation-card" aria-label="SafeLab account activation">
            <header class="apple-login-brand apple-activation-brand">
                <span class="apple-login-mark"><i data-lucide="shield-check"></i></span>
                <h1>Activate your SafeLab account</h1>
                <p>Create a password to complete your secure invitation.</p>
            </header>

            <div class="apple-invitation-identity">
                <span><i data-lucide="user-check"></i></span>
                <div>
                    <strong>{{ $invitation->full_name }}</strong>
                    <small>{{ $invitation->email }}</small>
                </div>
                <b>{{ $invitation->role?->role_name ?? 'SafeLab User' }}</b>
            </div>

            <form method="POST" action="{{ route('invitation.store', $token) }}" class="apple-login-form apple-activation-form">
                @csrf
                <label for="activationPassword">Password
                    <span class="apple-login-input apple-password-input">
                        <i data-lucide="lock-keyhole"></i>
                        <input id="activationPassword" name="password" type="password" autocomplete="new-password" required autofocus>
                        <button type="button" data-password-toggle="activationPassword" aria-label="Show password">
                            <i class="apple-password-show" data-lucide="eye"></i>
                            <i class="apple-password-hide" data-lucide="eye-off"></i>
                        </button>
                    </span>
                    <small class="apple-password-rule">Minimum 8 characters</small>
                    @error('password')<small class="apple-login-error">{{ $message }}</small>@enderror
                </label>

                <label for="activationPasswordConfirmation">Confirm password
                    <span class="apple-login-input apple-password-input">
                        <i data-lucide="lock-keyhole"></i>
                        <input id="activationPasswordConfirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                        <button type="button" data-password-toggle="activationPasswordConfirmation" aria-label="Show password confirmation">
                            <i class="apple-password-show" data-lucide="eye"></i>
                            <i class="apple-password-hide" data-lucide="eye-off"></i>
                        </button>
                    </span>
                </label>

                <button type="submit" class="apple-login-submit">Activate Account <i data-lucide="arrow-right"></i></button>
            </form>
        </section>

        <footer class="apple-login-footer apple-activation-footer">
            <i data-lucide="timer"></i>
            This secure invitation expires {{ $invitation->expires_at->timezone(config('app.operational_timezone'))->format('d M Y, H:i') }}.
        </footer>
    </main>

    <script>
        document.querySelectorAll('[data-password-toggle]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = document.getElementById(button.dataset.passwordToggle);
                const isHidden = input.type === 'password';

                input.type = isHidden ? 'text' : 'password';
                button.classList.toggle('is-visible', isHidden);
                button.setAttribute('aria-label', isHidden
                    ? button.getAttribute('aria-label').replace('Show', 'Hide')
                    : button.getAttribute('aria-label').replace('Hide', 'Show'));
            });
        });
    </script>
</body>
</html>
