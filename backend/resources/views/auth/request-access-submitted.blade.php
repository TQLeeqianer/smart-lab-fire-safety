<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>try { const theme = localStorage.getItem('smartlab.theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}</script>
    <title>Request Submitted</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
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
