<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Shift handover {{ $handover->label() }}</title>
<style>
    @page { margin: 28px 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10px; line-height: 1.45; }
    h1 { margin: 0; font-size: 20px; }
    h2 { margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 12.5px; color: #0f172a; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; text-align: left; vertical-align: top; }
    .grid th, .grid td { border: 1px solid #e2e8f0; }
    .grid th { background: #f1f5f9; }
    .muted { color: #64748b; font-weight: normal; }
    .brand { color: #2563eb; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .stats td { width: 25%; padding: 8px; border: 1px solid #e2e8f0; }
    .stats b { display: block; font-size: 16px; }
    .risk { color: #b91c1c; font-weight: bold; }
    .warn { color: #b45309; font-weight: bold; }
    .so-far { margin: 8px 0 0; padding: 6px 9px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; }
    .notes { padding: 8px 10px; background: #f1f5f9; white-space: pre-line; }
    .sign td { padding-top: 28px; width: 50%; }
    .sign span { display: block; border-top: 1px solid #94a3b8; padding-top: 3px; color: #64748b; margin-right: 24px; }
    .foot { position: fixed; bottom: -26px; left: 0; right: 0; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
@php($time = fn (string $iso, string $format = 'H:i') => \Illuminate\Support\Carbon::parse($iso)->local()->format($format))
<div class="foot">SafeLab Sentinel shift handover &middot; {{ $handover->label() }} &middot; made {{ $handover->updated_at->local()->format('d M Y, H:i') }} &middot; times are {{ config('app.operational_timezone') }}</div>
<div class="brand">SAFELAB SENTINEL</div>
<h1>Shift handover</h1>
<p>{{ $handover->label() }}</p>
@unless($handover->complete)<p class="so-far">Made before the shift ended: covers the shift up to {{ $time($s['until']) }}.</p>@endunless

<table class="stats"><tr>
    <td>Alerts on this shift<b>{{ $s['counts']['alerts'] }}</b></td>
    <td>Still open<b class="{{ count($s['open']) ? 'risk' : '' }}">{{ count($s['open']) }}</b></td>
    <td>Sensors to look at<b class="{{ count($s['sensors']) ? 'warn' : '' }}">{{ count($s['sensors']) }}</b></td>
    <td>Fire equipment due<b class="{{ count($s['equipment']) ? 'warn' : '' }}">{{ count($s['equipment']) }}</b></td>
</tr></table>

<h2>On duty</h2>
<p>@forelse($s['staff'] as $person){{ $person['name'] }}@if($person['substitute']) (substitute)@endif <span class="muted">({{ $person['attendance'] }})</span>@if(! $loop->last), @endif @empty Nobody was rostered. @endforelse</p>

<h2>Notes for the next shift</h2>
<p class="notes">{{ $handover->notes ?: 'No notes were left.' }}</p>
@if($handover->notes_at)<p class="muted">By {{ $handover->notesAuthor?->full_name ?? 'someone' }}, {{ $handover->notes_at->local()->format('d M, H:i') }}</p>@endif

<h2>Still open</h2>
@if($s['open'])
    <table class="grid"><tr><th style="width:18%">Since</th><th>Alert</th><th>Room</th><th>Status</th></tr>
    @foreach($s['open'] as $alert)<tr><td>{{ $time($alert['at'], 'd M, H:i') }}</td><td class="risk">{{ $alert['type'] }}{{ $alert['practice'] ? ' (practice)' : '' }}</td><td>{{ $alert['room'] }}</td><td>{{ $alert['status'] }}</td></tr>@endforeach
    </table>
@else<p class="muted">No open alerts.</p>@endif

<h2>Alerts on this shift</h2>
@if($s['alerts'])
    <table class="grid"><tr><th style="width:10%">Time</th><th>Alert</th><th>Room</th><th>What happened</th></tr>
    @foreach($s['alerts'] as $alert)<tr><td>{{ $time($alert['at']) }}</td><td>{{ $alert['type'] }}{{ $alert['practice'] ? ' (practice)' : '' }}</td><td>{{ $alert['room'] }}</td><td>@if($alert['acknowledgedBy'])Answered by {{ $alert['acknowledgedBy'] }} after {{ $alert['acknowledgedAfter'] }}. @endif @if($alert['resolvedBy'])Closed by {{ $alert['resolvedBy'] }}.@elseif(in_array($alert['status'], ['New', 'Acknowledged'], true))Still open.@else{{ $alert['status'] }}.@endif</td></tr>@endforeach
    </table>
@else<p class="muted">A quiet shift: no alerts.</p>@endif
@foreach($s['rollCalls'] as $call)<p>Roll call at {{ $call['point'] ?? 'the assembly point' }} from {{ $time($call['started']) }}{{ $call['practice'] ? ' (practice)' : '' }}: {{ $call['safe'] }} safe, {{ $call['help'] }} needed help.</p>@endforeach

<h2>Sensors to look at</h2>
@if($s['sensors'])
    <table class="grid"><tr><th style="width:18%">Sensor</th><th style="width:28%">Room</th><th>Problem</th></tr>
    @foreach($s['sensors'] as $sensor)<tr><td>{{ $sensor['code'] }}</td><td>{{ $sensor['room'] ?? '--' }}</td><td class="{{ $sensor['risk'] === 'high' ? 'risk' : 'warn' }}">{{ $sensor['problem'] }}</td></tr>@endforeach
    </table>
@else<p class="muted">Every sensor is online and healthy.</p>@endif

<h2>Fire equipment due</h2>
@if($s['equipment'])
    <table class="grid"><tr><th>Equipment</th><th style="width:28%">Room</th><th>Due</th></tr>
    @foreach($s['equipment'] as $item)<tr><td>{{ $item['name'] }}</td><td>{{ $item['room'] }}</td><td class="warn">{{ $item['problem'] }}</td></tr>@endforeach
    </table>
@else<p class="muted">All fire equipment is checked and in date.</p>@endif

@if($s['repairs'])
    <h2>Repairs still open</h2>
    <table class="grid"><tr><th>Repair</th><th style="width:28%">Room</th><th style="width:22%">Status</th></tr>
    @foreach($s['repairs'] as $repair)<tr><td>{{ $repair['title'] }}</td><td>{{ $repair['room'] ?? '--' }}</td><td>{{ $repair['status'] }}</td></tr>@endforeach
    </table>
@endif

@if($s['next'])<h2>Next shift</h2><p>{{ $time($s['next']['start'], 'D d M, H:i') }} to {{ $time($s['next']['end']) }}: {{ $s['next']['staff'] ? implode(', ', $s['next']['staff']) : 'nobody named' }}</p>@endif

<table class="sign"><tr><td><span>Handed over by</span></td><td><span>Taken over by</span></td></tr></table>
</body>
</html>
