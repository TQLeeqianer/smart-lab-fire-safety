<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>document.documentElement.dataset.theme = 'dark'; document.documentElement.dataset.glass = 'liquid'; try { if (localStorage.getItem('smartlab.theme') === 'light') document.documentElement.dataset.theme = 'light'; if (localStorage.getItem('smartlab.glass')) document.documentElement.dataset.glass = localStorage.getItem('smartlab.glass'); } catch (error) {}</script>
    <title>Request Submitted</title>
    @vite(['resources/css/app.css'])
</head>
<body class="apple-login-page">
<main class="apple-login-shell">
    <section class="apple-login-card">
        <header class="apple-login-brand"><span class="apple-login-mark">S</span><h1>Request Submitted</h1><p>An administrator will review your details. An activation link will be issued only after approval.</p></header>
        <div class="apple-login-form"><a class="apple-login-submit" href="{{ route('admin.login') }}">Return to sign in</a></div>
    </section>
</main>
</body>
</html>
