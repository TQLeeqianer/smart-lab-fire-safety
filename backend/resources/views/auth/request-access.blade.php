<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Request SafeLab Access</title>@vite(['resources/css/app.css'])</head>
<body class="apple-login-body">
<main class="apple-login-shell">
    <section class="apple-login-card">
        <header><span class="apple-brand-mark">S</span><h1>Request Access</h1><p>Submit your staff details for administrator review.</p></header>
        @if($errors->has('identity'))<div class="apple-login-error">{{ $errors->first('identity') }}</div>@endif
        <form method="POST" action="{{ route('access-request.store') }}">@csrf
            <label>Full Name<input name="full_name" value="{{ old('full_name') }}" required>@error('full_name')<small>{{ $message }}</small>@enderror</label>
            <label>Email Address<input name="email" type="email" value="{{ old('email') }}" required>@error('email')<small>{{ $message }}</small>@enderror</label>
            <label>Phone Number<input name="phone_number" type="tel" value="{{ old('phone_number') }}" required>@error('phone_number')<small>{{ $message }}</small>@enderror</label>
            <label>Staff ID<input name="staff_id" value="{{ old('staff_id') }}" required>@error('staff_id')<small>{{ $message }}</small>@enderror</label>
            <label>Department<input name="department" value="{{ old('department') }}"></label>
            <button class="apple-primary-button" type="submit">Submit Request</button>
        </form>
        <a href="{{ route('admin.login') }}">Return to sign in</a>
    </section>
</main>
</body>
</html>
