<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Assembly point check-in | SafeLab Sentinel</title>
<style>
    :root { color-scheme: light dark; --bg: #f2f2f7; --card: #fff; --text: #1c1c1e; --muted: #6b6b70; --line: #e3e3e8; --ok: #1f8f3a; --on-ok: #fff; --ok-soft: #e3f6e8; --risk: #d70015; --risk-soft: #fde7e9; --accent: #0a66d6; }
    @media (prefers-color-scheme: dark) { :root { --bg: #000; --card: #1c1c1e; --text: #f2f2f7; --muted: #a1a1a6; --line: #38383a; --ok: #32d74b; --on-ok: #04210c; --ok-soft: #12301a; --risk: #ff6961; --risk-soft: #3a1416; --accent: #4da3ff; } }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 20px 16px 40px; color: var(--text); background: var(--bg); font: 16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    main { max-width: 460px; margin: 0 auto; }
    .brand { margin: 0 0 14px; color: var(--accent); font-size: 12px; font-weight: 700; letter-spacing: .08em; }
    h1 { margin: 0 0 4px; font-size: 26px; line-height: 1.2; }
    .where { margin: 0 0 20px; color: var(--muted); }
    .card { padding: 20px; border-radius: 18px; background: var(--card); }
    label { display: block; margin-bottom: 16px; font-size: 14px; font-weight: 600; }
    label span { display: block; margin-bottom: 6px; }
    small.lang { display: block; color: var(--muted); font-size: 12px; font-weight: 500; }
    input, select { width: 100%; height: 50px; padding: 0 14px; border: 1px solid var(--line); border-radius: 12px; color: var(--text); background: var(--bg); font: inherit; }
    .error { display: block; margin-top: 6px; color: var(--risk); font-size: 13px; }
    button { display: block; width: 100%; min-height: 64px; margin-top: 12px; padding: 10px 16px; border: 0; border-radius: 14px; font: inherit; font-size: 19px; font-weight: 700; cursor: pointer; }
    button small { display: block; font-size: 13px; font-weight: 500; opacity: .85; }
    .safe { color: var(--on-ok); background: var(--ok); }
    .help { color: var(--risk); background: var(--risk-soft); }
    .done { margin-bottom: 16px; padding: 16px; border-radius: 14px; background: var(--ok-soft); }
    .done.is-help { background: var(--risk-soft); }
    .done strong { display: block; font-size: 18px; }
    .idle { padding: 18px; border-radius: 14px; background: var(--card); }
    .practice { margin: 0 0 14px; padding: 10px 12px; border-radius: 12px; background: var(--risk-soft); font-size: 14px; }
</style>
</head>
<body>
<main>
    <p class="brand">SAFELAB SENTINEL</p>
    <h1>Fire assembly point</h1>
    <p class="where">{{ $point->name }} &middot; {{ $point->building->name }}</p>

    @if(! $call)
        <div class="idle">
            <strong>No roll call is running right now.</strong>
            <p>If there is a fire, leave the building by the nearest safe exit, close the doors behind you and come to {{ $point->name }}. Do not use the lift.</p>
            <p class="lang">Tiada panggilan nama sekarang. Jika berlaku kebakaran, keluar ikut pintu keselamatan terdekat dan berkumpul di sini.<br>现在没有点名。如果发生火灾，请从最近的安全出口离开大楼，到这里集合。</p>
        </div>
    @else
        @if($call->practice)<p class="practice">This is a practice roll call.</p>@endif
        @if($call->movedToBackup())<p class="practice moved" role="alert"><b>This assembly point cannot be used now. Go to {{ $point->backup_name }}.</b>@if($point->backup_latitude !== null) <a href="https://maps.google.com/?q={{ $point->backup_latitude }},{{ $point->backup_longitude }}" target="_blank" rel="noopener">Show me the way</a>@endif<br>Already there or on your way? You can still say you are safe below.<span class="lang" style="display:block;margin-top:6px">{{ __('safety.ui.changed_body', ['old' => $point->name, 'new' => $point->backup_name], 'ms') }}<br>{{ __('safety.ui.changed_body', ['old' => $point->name, 'new' => $point->backup_name], 'zh') }}</span></p>@endif
        @if($answer)
            <div class="done {{ $answer->needs_help ? 'is-help' : '' }}" role="status">
                <strong>{{ $answer->needs_help ? 'Help is on the way, '.$answer->name.'.' : 'Thank you, '.$answer->name.'. You are marked safe.' }}</strong>
                {{ $answer->needs_help ? 'The team can see you need help. Stay where you are if it is safe.' : 'Stay at the assembly point until the team says it is safe to go back in.' }}
                <small class="lang">{{ $answer->needs_help ? 'Bantuan sedang datang. 救援正在赶来。' : 'Anda ditanda selamat. 你已被标记为安全。' }} &middot; {{ $answer->checked_in_at->local()->format('H:i') }}</small>
            </div>
            <p class="where">Wrong answer? Change it below.</p>
        @endif
        <form class="card" method="post" action="{{ route('muster.store', $point->token) }}">
            @csrf
            <label><span>Your name <small class="lang">Nama anda · 你的名字</small></span><input name="name" value="{{ old('name', $name) }}" autocomplete="name" required maxlength="80">@error('name')<span class="error">{{ $message }}</span>@enderror</label>
            <label><span>Room you were in <small class="lang">Bilik anda tadi · 你刚才在的房间</small></span>
                <select name="room"><option value="">Not in a room / not sure</option>@foreach($rooms as $room)<option @selected(old('room', $answer?->room ?? $signedInRoom) === $room)>{{ $room }}</option>@endforeach</select>
            </label>
            <button class="safe" type="submit" name="status" value="safe">I am safe<small>Saya selamat · 我安全</small></button>
            <button class="help" type="submit" name="status" value="help">I need help<small>Saya perlukan bantuan · 我需要帮助</small></button>
        </form>
    @endif
</main>
</body>
</html>
