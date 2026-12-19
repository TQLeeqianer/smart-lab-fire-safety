<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>Set a new SafeLab password</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="apple-login-page apple-activation-page">
    <main class="apple-login-shell apple-activation-shell">
        <section class="apple-login-card apple-activation-card" aria-label="Set a new password">
            <header class="apple-login-brand apple-activation-brand">
                <span class="apple-login-mark"><i data-lucide="key-round"></i></span>
                <h1>Set a new password</h1>
                <p>Choose a new password for your SafeLab account. You will use it on the website and in the app.</p>
            </header>

            @if ($expired)
                <p class="apple-login-error apple-login-expired" role="alert" data-reset-error>This link is not valid any more. It may have expired or been used already. Ask for a new one.</p>
                <div class="apple-login-form"><a class="apple-login-submit" href="{{ route('password.request', ['email' => $email]) }}">Ask for a new link <i data-lucide="arrow-right"></i></a></div>
            @else
            <form method="POST" action="{{ route('password.update') }}" class="apple-login-form apple-activation-form">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label for="email">Email Address
                    <span class="apple-login-input"><i data-lucide="mail"></i><input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required @if (! old('email', $email)) autofocus @endif></span>
                    @error('email')<small class="apple-login-error" data-reset-error>{{ $message }}</small>@enderror
                </label>

                <label for="resetPassword">New password
                    <span class="apple-login-input apple-password-input">
                        <i data-lucide="lock-keyhole"></i>
                        <input id="resetPassword" name="password" type="password" autocomplete="new-password" required @if (old('email', $email)) autofocus @endif>
                        <button type="button" data-password-toggle="resetPassword" aria-label="Show password">
                            <i class="apple-password-show" data-lucide="eye"></i>
                            <i class="apple-password-hide" data-lucide="eye-off"></i>
                        </button>
                    </span>
                    <small class="apple-password-rule">Minimum 8 characters</small>
                    @error('password')<small class="apple-login-error">{{ $message }}</small>@enderror
                </label>

                <label for="resetPasswordConfirmation">Confirm new password
                    <span class="apple-login-input apple-password-input">
                        <i data-lucide="lock-keyhole"></i>
                        <input id="resetPasswordConfirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                        <button type="button" data-password-toggle="resetPasswordConfirmation" aria-label="Show password confirmation">
                            <i class="apple-password-show" data-lucide="eye"></i>
                            <i class="apple-password-hide" data-lucide="eye-off"></i>
                        </button>
                    </span>
                </label>

                <button type="submit" class="apple-login-submit">Save new password <i data-lucide="arrow-right"></i></button>
            </form>
            @endif
            @if (! $expired && $errors->has('email'))
                <a class="apple-login-link" href="{{ route('password.request', ['email' => old('email', $email)]) }}">Ask for a new link</a>
            @endif
        </section>

        <footer class="apple-login-footer apple-activation-footer">
            <i data-lucide="timer"></i>
            This link works once, for {{ $minutes }} minutes after it was sent. Saving signs you out of the app on every phone.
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
