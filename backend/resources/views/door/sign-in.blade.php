<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $room->name }} sign-in | SafeLab Sentinel</title>
<style>
    :root { color-scheme: light dark; --bg: #f2f2f7; --card: #fff; --text: #1c1c1e; --muted: #6b6b70; --line: #e3e3e8; --ok: #1f8f3a; --on-ok: #fff; --ok-soft: #e3f6e8; --risk: #d70015; --risk-soft: #fde7e9; --accent: #0a66d6; --on-accent: #fff; }
    @media (prefers-color-scheme: dark) { :root { --bg: #000; --card: #1c1c1e; --text: #f2f2f7; --muted: #a1a1a6; --line: #38383a; --ok: #32d74b; --on-ok: #04210c; --ok-soft: #12301a; --risk: #ff6961; --risk-soft: #3a1416; --accent: #4da3ff; --on-accent: #001a33; } }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 20px 16px 40px; color: var(--text); background: var(--bg); font: 16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    main { max-width: 460px; margin: 0 auto; }
    .brand { margin: 0 0 14px; color: var(--accent); font-size: 12px; font-weight: 700; letter-spacing: .08em; }
    h1 { margin: 0 0 4px; font-size: 26px; line-height: 1.2; }
    .where { margin: 0 0 20px; color: var(--muted); }
    .card { padding: 20px; border-radius: 18px; background: var(--card); }
    label { display: block; margin-bottom: 16px; font-size: 14px; font-weight: 600; }
    label span { display: block; margin-bottom: 6px; }
    .lang { display: block; color: var(--muted); font-size: 12px; font-weight: 500; }
    input { width: 100%; height: 50px; padding: 0 14px; border: 1px solid var(--line); border-radius: 12px; color: var(--text); background: var(--bg); font: inherit; }
    .error { display: block; margin-top: 6px; color: var(--risk); font-size: 13px; }
    button, .button { display: block; width: 100%; min-height: 60px; margin-top: 12px; padding: 10px 16px; border: 0; border-radius: 14px; font: inherit; font-size: 19px; font-weight: 700; text-align: center; text-decoration: none; cursor: pointer; }
    button small, .button small { display: block; font-size: 13px; font-weight: 500; opacity: .85; }
    .in { color: var(--on-accent); background: var(--accent); }
    .out { color: var(--text); background: var(--line); }
    .status { margin-bottom: 16px; padding: 16px; border-radius: 14px; background: var(--ok-soft); }
    .status strong { display: block; font-size: 18px; }
    .alarm { margin-bottom: 18px; padding: 18px; border-radius: 16px; color: #fff; background: #d70015; }
    .alarm strong { display: block; font-size: 22px; }
    .alarm .button { color: #d70015; background: #fff; }
    .class { margin: 0 0 16px; padding: 14px 16px; border-radius: 14px; background: var(--card); font-size: 15px; }
    .class strong { display: block; }
    .privacy { margin: 14px 2px 0; color: var(--muted); font-size: 12px; }
    .login { color: var(--accent); background: transparent; border: 2px solid var(--accent); }
    .switch { background: none; border: 0; padding: 0; color: inherit; text-decoration: underline; font: inherit; cursor: pointer; }
    .or { margin: 16px 0 8px; color: var(--muted); font-size: 13px; text-align: center; }
</style>
</head>
<body>
<main>
    <p class="brand">SAFELAB SENTINEL</p>
    @if($evacuating)
        <div class="alarm" role="alert">
            <strong>Fire alarm. Leave the building now.</strong>
            Go to {{ $point->currentName() }}.@if($point->isClosedNow()) {{ $point->name }} cannot be used today.@endif Do not use the lift.
            <span class="lang" style="color:#fff">Penggera kebakaran. Keluar sekarang. · 火警，请立即离开大楼。@if($point->isClosedNow())<br>{{ __('safety.ui.changed_body', ['old' => $point->name, 'new' => $point->currentName()], 'ms') }}<br>{{ __('safety.ui.changed_body', ['old' => $point->name, 'new' => $point->currentName()], 'zh') }}@endif</span>
            <a class="button" href="{{ $point->checkInUrl() }}">I am out, tell the team<small>Saya sudah keluar · 我已离开</small></a>
        </div>
    @endif
    <h1>{{ $room->name }}</h1>
    <p class="where">{{ $buildingName ?? 'Lab' }} &middot; sign in when you go in, sign out when you leave</p>

    @if($current && $current->area_id === $room->id)
        <div class="status" role="status">
            <strong>{{ $current->name }}, you are signed in.</strong>
            Since {{ $current->signed_in_at->local()->format('H:i') }}. If there is a fire, the team will know you were here.
            @if($current->labClass && $currentTeacher && $currentTeacher->id === $current->user_id)<br><b>Signed in as {{ $current->labClass->lecturer_id === $current->user_id ? 'the lecturer' : 'today\'s cover lecturer' }} for {{ $current->labClass->name }}.</b> Your students' scans show on your attendance list; in a fire you tick them off.
            @elseif($current->labClass)<br><b>Marked present for {{ $current->labClass->name }} as a student.</b>@endif
            @if($current->labClass) You are signed out when it ends at {{ substr((string) $current->labClass->ends_at, 0, 5) }}.@endif
            @if($current->latitude === null)<br><small>Location was not shared, so during a fire your "I am safe" is checked by your lecturer instead.</small>@endif
            <span class="lang">Anda sudah mendaftar masuk. · 你已签到。</span>
        </div>
        <form class="card" method="post" action="{{ route('door.sign-out', $code->token) }}">
            @csrf
            <button class="out" type="submit">Sign out<small>Daftar keluar · 签退</small></button>
        </form>
    @else
        @if(session('signedOut'))<div class="status" role="status"><strong>Signed out. Thank you.</strong><span class="lang">Sudah daftar keluar. · 已签退。</span></div>@endif
        @if($current)<p class="where">You are still signed in to {{ $current->room?->name }}. Signing in here signs you out there.</p>@endif
        @if($user && $nextClass)
            <div class="class"><strong>{{ $nextClass->name }}</strong>{{ $nextClass->timeLabel() }}. @if($teacher && $teacher->id === $user->id && $nextClass->lecturer_id !== $user->id)You are covering this class today for {{ $nextClass->lecturer?->full_name }}: signing in shows you are in the lab, and in a fire you tick off its students.@elseif($nextClass->lecturer_id === $user->id)You teach this class: signing in shows you are in the lab, and in a fire you tick off its students.@else Signing in marks you present as a student.@endif</div>
        @elseif($user && $coverable)
            <div class="class"><strong>{{ $coverable->name }}</strong>{{ $coverable->timeLabel() }}. {{ $coverable->lecturer?->full_name ?? 'Its lecturer' }} has not signed in. Covering it today? Signing in below makes the class list yours for today; {{ $coverable->lecturer ? 'they and ' : '' }}the lab manager are told.</div>
        @elseif($user)
            <div class="class">No class of yours in this lab right now. Signing in still tells the team you are here.</div>
        @endif
        <form class="card" method="post" action="{{ route('door.sign-in', $code->token) }}" data-locate>
            @csrf
            <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy_m">
            @if($user)
                <p style="margin:0 0 4px">Signed in on this phone as <b>{{ $user->full_name ?: $user->name }}</b> &middot; {{ $user->role?->role_name ?? 'No role' }}. <button type="submit" form="door-switch" class="switch">Not you? Log out</button></p>
            @else
                <label><span>Your name <small class="lang">Nama anda · 你的名字</small></span><input name="name" value="{{ old('name', $name) }}" autocomplete="name" required maxlength="80">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
            @endif
            @if($user && $coverable)
                <button class="in" type="submit" name="cover" value="{{ $coverable->id }}">I am covering {{ $coverable->name }} today<small>Sign in and take today's class list</small></button>
                <button class="out" type="submit" style="margin-top:8px">Just sign in to {{ $room->name }}</button>
            @else
                <button class="in" type="submit">Sign in to {{ $room->name }}<small>Daftar masuk · 签到</small></button>
            @endif
            @unless($user)
                <p class="or">Student or lecturer with a class here?</p>
                <a class="button login" href="{{ $loginUrl }}">Log in to check in to class<small>Only once on this phone</small></a>
            @endunless
            <p class="privacy">Your phone will ask to share its location. It is kept with this sign-in so that, in a fire, "I am safe" can be checked against where you were. Only the safety team sees it. You can say no and still sign in.</p>
        </form>
    @endif
    @if($user)<p class="or"><a href="{{ route($user->adminHomeRoute()) }}" style="color:var(--accent)">Back to SafeLab</a></p>@endif
    @if($user)<form id="door-switch" method="post" action="{{ route('door.switch', $code->token) }}" hidden>@csrf</form>@endif
</main>
<script>
// Read where the phone is when it signs in, then send the form. A refusal or a slow fix still signs in.
document.querySelectorAll('form[data-locate]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.sent || !('geolocation' in navigator)) return;
        event.preventDefault();
        // form.submit() drops which button was pressed (taking over a class or not), so carry it in a hidden field.
        if (event.submitter && event.submitter.name) {
            const chosen = document.createElement('input');
            chosen.type = 'hidden';
            chosen.name = event.submitter.name;
            chosen.value = event.submitter.value;
            form.appendChild(chosen);
        }
        form.querySelectorAll('button[type=submit]').forEach((button) => { button.disabled = true; });
        const send = () => { form.dataset.sent = '1'; form.submit(); };
        navigator.geolocation.getCurrentPosition((position) => {
            form.latitude.value = position.coords.latitude;
            form.longitude.value = position.coords.longitude;
            form.accuracy_m.value = Math.round(position.coords.accuracy);
            send();
        }, send, { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 });
    });
});
</script>
</body>
</html>
