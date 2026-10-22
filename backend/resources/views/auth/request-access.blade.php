<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <script>try { const theme = localStorage.getItem('smartlab.theme'); if (theme === 'light' || theme === 'dark') document.documentElement.dataset.theme = theme; } catch (error) {}</script>
    <title>Request SafeLab Access</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="apple-login-page">
<main class="apple-login-shell">
    <section class="apple-login-card">
        <header class="apple-login-brand"><span class="apple-login-mark">S</span><h1>Request Access</h1><p>Submit your staff details for administrator review.</p></header>
        @if($errors->has('identity'))<div class="apple-login-error">{{ $errors->first('identity') }}</div>@endif
        <form method="POST" action="{{ route('access-request.store') }}" class="apple-login-form">@csrf
            <label>Full Name<span class="apple-login-input"><input name="full_name" value="{{ old('full_name') }}" required></span>@error('full_name')<small class="apple-login-error">{{ $message }}</small>@enderror</label>
            <label>Email Address<span class="apple-login-input"><input name="email" type="email" value="{{ old('email') }}" required></span>@error('email')<small class="apple-login-error">{{ $message }}</small>@enderror</label>
            <label>Phone Number<span class="apple-login-input"><input name="phone_number" type="tel" value="{{ old('phone_number') }}" required></span>@error('phone_number')<small class="apple-login-error">{{ $message }}</small>@enderror</label>
            <label>Staff ID<span class="apple-login-input"><input name="staff_id" value="{{ old('staff_id') }}" required></span>@error('staff_id')<small class="apple-login-error">{{ $message }}</small>@enderror</label>
            <label>Department<span class="apple-login-input"><input name="department" value="{{ old('department') }}"></span></label>
            <button class="apple-login-submit" type="submit">Submit Request</button>
        </form>
        <a class="apple-login-link" href="{{ route('admin.login') }}">Return to sign in</a>
    </section>
</main>
</body>
</html>
