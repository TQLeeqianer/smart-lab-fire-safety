<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Hot work permit HW-{{ str_pad((string) $permit->id, 4, '0', STR_PAD_LEFT) }}</title>
<style>
    @page { margin: 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 11px; line-height: 1.5; }
    h1 { margin: 0; font-size: 24px; }
    h2 { margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 6px 8px; border: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
    th { width: 28%; color: #64748b; font-weight: normal; background: #f8fafc; }
    .brand { color: #2563eb; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .ref { float: right; text-align: right; color: #64748b; }
    .ref strong { display: block; color: #0f172a; font-size: 16px; }
    .banner { margin: 12px 0 0; padding: 10px 12px; border: 2px solid #dc2626; color: #991b1b; font-size: 13px; font-weight: bold; }
    .tick { font-family: DejaVu Sans, sans-serif; color: #15803d; font-weight: bold; }
    .sign td { height: 46px; }
    .muted { color: #64748b; }
</style>
</head>
<body>
<div class="ref"><strong>HW-{{ str_pad((string) $permit->id, 4, '0', STR_PAD_LEFT) }}</strong>Issued {{ $permit->created_at->local()->format('d M Y, H:i') }}</div>
<div class="brand">SAFELAB SENTINEL</div>
<h1>Hot work permit</h1>
<p class="banner">Keep this permit at the work area until the fire watch is signed off. If a fire starts, raise the alarm, use the extinguisher only if it is safe and leave.</p>

<h2>The work</h2>
<table>
    <tr><th>Room</th><td>{{ $permit->room?->name ?? '--' }}@if($permit->room?->room_code) ({{ $permit->room->room_code }})@endif</td></tr>
    <tr><th>Work</th><td>{{ $permit->work }}</td></tr>
    <tr><th>Done by</th><td>{{ $permit->done_by }}</td></tr>
    <tr><th>Allowed from</th><td>{{ $permit->starts_at->local()->format('D d M Y, H:i') }} to {{ $permit->ends_at->local()->format('H:i') }}</td></tr>
    <tr><th>Fire watch</th><td>{{ $permit->fire_watch_minutes }} minutes after the work stops (until {{ $permit->watchEndsAt()->local()->format('H:i') }} if it ends on time)</td></tr>
    <tr><th>Issued by</th><td>{{ $permit->issuer?->full_name ?? '--' }}</td></tr>
</table>

<h2>Precautions confirmed before issuing</h2>
<table>
    @foreach($precautions as $key => $label)
        <tr><td style="width: 6%" class="tick">{{ in_array($key, $permit->precautions ?? [], true) ? '✔' : '' }}</td><td>{{ $label }}</td></tr>
    @endforeach
</table>
<p class="muted" style="margin-top: 6px">Smoke and heat alerts from this room during the work and the fire watch still go out to the team as normal, marked as hot work.</p>

<h2>Fire watch sign-off</h2>
@if($permit->signed_off_at)
    <p>Signed off by {{ $permit->signer?->full_name ?? 'someone' }} at {{ $permit->signed_off_at->local()->format('d M Y, H:i') }}.</p>
@else
    <table class="sign">
        <tr><th>Fire watch by (name and signature)</th><td></td></tr>
        <tr><th>Area checked safe at (time)</th><td></td></tr>
    </table>
@endif
</body>
</html>
