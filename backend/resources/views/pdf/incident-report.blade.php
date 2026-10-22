<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Incident report {{ $reference }}</title>
<style>
    @page { margin: 28px 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10px; line-height: 1.45; }
    h1 { margin: 0; font-size: 20px; }
    h2 { margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 12.5px; color: #0f172a; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; text-align: left; vertical-align: top; }
    .grid th, .grid td { border: 1px solid #e2e8f0; }
    .grid th { background: #f1f5f9; font-weight: bold; }
    .facts th { width: 26%; color: #64748b; font-weight: normal; }
    .muted { color: #64748b; }
    .head td { padding: 0; vertical-align: bottom; }
    .brand { color: #2563eb; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .ref { text-align: right; color: #64748b; }
    .ref strong { display: block; color: #0f172a; font-size: 14px; }
    .severity { font-weight: bold; }
    .severity.critical { color: #b91c1c; }
    .severity.other { color: #b45309; }
    .practice { margin: 10px 0 0; padding: 7px 10px; border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; font-weight: bold; }
    .over { color: #b91c1c; font-weight: bold; }
    .num { text-align: right; white-space: nowrap; }
    .chart { margin: 4px 0 6px; }
    .chart td { padding: 0 1px; vertical-align: bottom; text-align: center; }
    .bar { background: #fb923c; }
    .bar.trigger { background: #dc2626; }
    .chart .label { padding-top: 2px; color: #64748b; font-size: 7.5px; vertical-align: top; }
    .chart .value { color: #475569; font-size: 7px; }
    .trigger-row td { background: #fef2f2; }
    .advice-head { font-size: 12px; font-weight: bold; color: #b91c1c; }
    .leave { margin-top: 6px; padding: 6px 9px; background: #f1f5f9; }
    .sign td { padding-top: 28px; width: 50%; }
    .sign span { display: block; border-top: 1px solid #94a3b8; padding-top: 3px; color: #64748b; margin-right: 24px; }
    .foot { position: fixed; bottom: -26px; left: 0; right: 0; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
@php($room = $briefing['room'])
@php($building = $briefing['building'])
@php($critical = in_array(strtolower($alert->severity_level), ['critical', 'high'], true))
<div class="foot">SafeLab Sentinel incident report {{ $reference }} &middot; generated {{ $generatedAt->local()->format('d M Y, H:i') }}@if($generatedBy) by {{ $generatedBy }}@endif &middot; times are {{ config('app.operational_timezone') }}</div>

<table class="head"><tr>
    <td><div class="brand">SAFELAB SENTINEL</div><h1>Incident report</h1></td>
    <td class="ref"><strong>{{ $reference }}</strong>{{ $alert->triggered_at->local()->format('d M Y, H:i:s') }}</td>
</tr></table>
@if($practice)<p class="practice">Practice alert from the device simulator or a drill. This was not a real incident and is not counted in the statistics.</p>@endif

<h2>Summary</h2>
<table class="grid facts">
    <tr><th>What happened</th><td><strong>{{ $alert->alert_type }}</strong> &middot; <span class="severity {{ $critical ? 'critical' : 'other' }}">{{ ucfirst($alert->severity_level) }}</span></td></tr>
    <tr><th>Where</th><td>{{ $room?->name ?? $alert->sensorNode?->location ?? 'Unknown room' }}@if($building), {{ $building->name }}@endif</td></tr>
    <tr><th>Sensor</th><td>{{ $alert->sensorNode?->node_code ?? '--' }}@if($alert->sensorNode?->location) ({{ $alert->sensorNode->location }})@endif</td></tr>
    <tr><th>Detected</th><td>{{ $alert->triggered_at->local()->format('d M Y, H:i:s') }}</td></tr>
    <tr><th>Outcome</th><td>{{ $outcome }}@if($alert->resolver) by {{ $alert->resolver->full_name }}@endif @if($alert->resolved_at) at {{ $alert->resolved_at->local()->format('H:i:s') }} ({{ \App\Services\IncidentReport::duration($alert->triggered_at, $alert->resolved_at) }} after detection)@endif</td></tr>
    @if($hotWork)<tr><th>Hot work</th><td>{{ $hotWork->work }} by {{ $hotWork->done_by }}, {{ $hotWork->starts_at->local()->format('H:i') }} to {{ $hotWork->ends_at->local()->format('H:i') }}, under permit HW-{{ str_pad((string) $hotWork->id, 4, '0', STR_PAD_LEFT) }}</td></tr>@endif
    @if($alert->resolution_remarks)<tr><th>Closing remarks</th><td>{{ $alert->resolution_remarks }}</td></tr>@endif
    @if($alert->escalated_at)<tr><th>Escalated</th><td>{{ $alert->escalated_at->local()->format('H:i:s') }}: nobody responded within {{ \App\Services\AlertEscalationService::ESCALATE_AFTER_MINUTES }} minutes</td></tr>@endif
</table>

<h2>Response times</h2>
<table class="grid">
    <tr><th>Stage</th><th>Time</th><th class="num">After detection</th></tr>
    @foreach($responseTimes as $stage)
        <tr><td>{{ $stage['label'] }}</td><td>{{ $stage['at']?->local()->format('H:i:s') ?? 'Not yet' }}</td><td class="num">{{ $stage['after'] ?? '--' }}</td></tr>
    @endforeach
</table>

<h2>Readings when the alert started</h2>
@if($briefing['readings'])
    <table class="grid">
        <tr><th>Reading</th><th>Value</th><th>Alarm level</th></tr>
        @foreach($briefing['readings'] as $reading)
            <tr><td>{{ $reading['label'] }}</td><td class="{{ $reading['over'] ? 'over' : '' }}">{{ $reading['value'] }}</td><td>{{ $reading['limit'] ?? '--' }}</td></tr>
        @endforeach
    </table>
@else
    <p class="muted">The reading that raised this alert was not kept.</p>
@endif
@if($briefing['trend'])<p style="margin-top:5px">{{ $briefing['trend'] }}</p>@endif

<h2>Readings around the alert</h2>
@if($samples)
    @php($low = floor(min(array_column($samples, 'temperature'))) - 1)
    @php($span = max(1, $peaks['temperature'] - $low))
    <p class="muted">Temperature from {{ intdiv(\App\Services\IncidentReport::BEFORE_SECONDS, 60) }} minute before the alert. Peak: {{ number_format($peaks['temperature'], 1) }} °C, smoke {{ $peaks['smoke'] }}{{ $peaks['flame'] ? ', flame seen' : '' }}. The red bar is the reading that raised the alert.</p>
    <table class="chart">
        <tr>@foreach($samples as $sample)<td style="height:80px"><div class="value">{{ number_format($sample['temperature'], 0) }}</div><div class="bar {{ $sample['trigger'] ? 'trigger' : '' }}" style="height:{{ max(3, (int) round(($sample['temperature'] - $low) / $span * 62)) }}px"></div></td>@endforeach</tr>
        <tr>@foreach($samples as $sample)<td class="label">{{ $sample['at']->local()->format('H:i:s') }}</td>@endforeach</tr>
    </table>
    <table class="grid">
        <tr><th>Time</th><th class="num">Temperature</th><th class="num">Smoke</th><th>Flame</th></tr>
        @foreach($samples as $sample)
            <tr class="{{ $sample['trigger'] ? 'trigger-row' : '' }}"><td>{{ $sample['at']->local()->format('H:i:s') }}{{ $sample['trigger'] ? '  (alert raised)' : '' }}</td><td class="num">{{ number_format($sample['temperature'], 1) }} °C</td><td class="num">{{ $sample['smoke'] }}</td><td>{{ $sample['flame'] ? 'Yes' : 'No' }}</td></tr>
        @endforeach
    </table>
@else
    <p class="muted">No readings were stored for this sensor around the alert.</p>
@endif

<h2>Who did what</h2>
<table class="grid">
    <tr><th style="width:18%">Time</th><th>Event</th></tr>
    @foreach($briefing['timeline'] as $event)
        <tr><td>{{ $event['at']->local()->format('H:i:s') }}</td><td>{{ $event['text'] }}</td></tr>
    @endforeach
    @foreach($briefing['responders']->filter(fn ($responder) => filled($responder->remarks)) as $responder)
        <tr><td>{{ $responder->acknowledged_at?->local()->format('H:i:s') }}</td><td>Remarks from {{ $responder->user?->full_name ?? 'the responder' }}: {{ $responder->remarks }}</td></tr>
    @endforeach
</table>

@if($rollCall)
    <h2>Roll call at the assembly point</h2>
    <p>{{ $rollCall->musterPoint?->name ?? 'Assembly point' }}: started {{ $rollCall->started_at->local()->format('H:i:s') }}@if($rollCall->ended_at), ended {{ $rollCall->ended_at->local()->format('H:i:s') }}@endif. {{ $rollCall->checkIns->where('needs_help', false)->count() }} safe, {{ $rollCall->checkIns->where('needs_help', true)->count() }} needed help.</p>
    @if($rollCall->checkIns->isNotEmpty())
        <table class="grid">
            <tr><th style="width:18%">Time</th><th>Name</th><th>Was in</th><th>Status</th></tr>
            @foreach($rollCall->checkIns as $checkIn)
                <tr><td>{{ $checkIn->checked_in_at->local()->format('H:i:s') }}</td><td>{{ $checkIn->name }}</td><td>{{ $checkIn->room ?? '--' }}</td><td class="{{ $checkIn->needs_help ? 'over' : '' }}">{{ $checkIn->needs_help ? 'Needed help' : 'Safe' }}</td></tr>
            @endforeach
        </table>
    @endif
@endif

@php($atRisk = $briefing['atRisk'])
<h2>Equipment in the room</h2>
@if($atRisk['items'])
    <p class="muted">{{ $atRisk['recorded'] ? 'As recorded when the alert started.' : 'What is in the room now; no record was kept when the alert started.' }}</p>
    <table class="grid">
        <tr><th>Item</th><th>Kind</th><th class="num">From sensor</th><th class="num">Value</th></tr>
        @foreach($atRisk['items'] as $item)
            <tr><td>{{ $item['name'] }}</td><td>{{ $item['type'] ?? '--' }}</td><td class="num">{{ $item['metres'] !== null ? $item['metres'].' m' : '--' }}</td><td class="num">{{ $item['value'] !== null ? 'RM '.number_format($item['value'], 2) : '--' }}</td></tr>
        @endforeach
        <tr><th colspan="3">Total value</th><th class="num">RM {{ number_format($atRisk['total'], 2) }}</th></tr>
    </table>
@else
    <p class="muted">No equipment is recorded for this room.</p>
@endif

@php($advice = $briefing['advice'])
<h2>If there is a fire in this room</h2>
<p class="advice-head">{{ $advice['headline'] }}</p>
<p>Extinguisher to use: <strong>{{ $advice['extinguisher'] }}</strong></p>
@foreach($advice['hazards'] as $hazard)
    <p><strong>{{ $hazard['label'] }}:</strong> {{ $hazard['advice'] }}<br><span class="muted">{{ implode(', ', $hazard['items']) }}</span></p>
@endforeach
@if($advice['equipment'])
    <p>Fire safety equipment in the room: {{ collect($advice['equipment'])->map(fn ($item) => $item['name'].($item['metres'] !== null ? ' ('.$item['metres'].' m from the sensor)' : ''))->join(', ') }}.</p>
@else
    <p class="over">No fire extinguisher or other fire safety equipment is recorded in this room.</p>
@endif
<p class="leave">{{ $advice['leave'] }}</p>

<h2>Sign-off</h2>
<table class="sign"><tr><td><span>Reviewed by (name and signature)</span></td><td><span>Date</span></td></tr></table>
</body>
</html>
