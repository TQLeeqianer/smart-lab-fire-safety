<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Smart Lab Safety Report</title>
<style>
    @page { margin: 28px 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10px; line-height: 1.45; }
    h1 { margin: 0; font-size: 20px; }
    h2 { margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 12.5px; color: #0f172a; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; text-align: left; vertical-align: top; }
    .grid th, .grid td { border: 1px solid #e2e8f0; }
    .grid th { background: #f1f5f9; }
    .num { text-align: right; }
    .muted { color: #64748b; font-weight: normal; }
    .brand { color: #2563eb; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .stats td { width: 25%; padding: 8px; border: 1px solid #e2e8f0; }
    .stats b { display: block; font-size: 15px; }
    .warn { color: #b45309; font-weight: bold; }
    .heat td, .heat th { width: 3.6%; padding: 2px 0; border: 1px solid #fff; font-size: 7px; text-align: center; }
    .heat th { color: #64748b; font-weight: normal; }
    .heat td.day { width: 6%; text-align: left; color: #64748b; }
    .foot { position: fixed; bottom: -26px; left: 0; right: 0; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
@php($dur = fn (?int $seconds) => $seconds === null ? '--' : \App\Services\EarlyWarningImpact::duration($seconds))
@php($limit = \App\Services\AlertEscalationService::ESCALATE_AFTER_MINUTES)
<div class="foot">SafeLab Sentinel safety report &middot; generated {{ $generatedAt->local()->format('d M Y, H:i') }}@if($generatedBy) by {{ $generatedBy }}@endif &middot; times are {{ config('app.operational_timezone') }} &middot; demo and drill alerts are not counted</div>
<div class="brand">SAFELAB SENTINEL</div>
<h1>Smart Lab Safety Report</h1>
<p>{{ $start ? \Illuminate\Support\Carbon::parse($start)->format('j M Y') : 'All time' }}@if($end) to {{ \Illuminate\Support\Carbon::parse($end)->format('j M Y') }}@endif @if($node) &middot; sensor {{ $node->node_code }}@endif</p>

<table class="stats"><tr>
    <td>Total alerts<b>{{ $totalAlerts }}</b></td>
    <td>Open alerts<b>{{ $openAlerts }}</b></td>
    <td>Assets at risk<b>{{ $riskAssets }}</b></td>
    <td>Typical time to answer<b>{{ $dur($a['response']['median']) }}</b></td>
</tr></table>

<h2>Early warning</h2>
<p>Fire alerts with a warning first: {{ $ew['warnedAlerts'] }} of {{ $ew['fireAlerts'] }}</p>
<p>Average head start before the alarm: {{ \App\Services\EarlyWarningImpact::duration($ew['averageLeadSeconds']) }}</p>
<p>Warnings that settled before the alarm: {{ $ew['settledWarnings'] }}</p>
<p>Equipment in those rooms: RM {{ number_format($ew['equipmentValue'], 2) }} ({{ $ew['equipmentCount'] }} items)</p>

<h2>How alerts were handled</h2>
@if($a['total'] === 0)
    <p class="muted">No alerts from sensors in this period.</p>
@else
    <table class="grid">
        <tr><th>Measure</th><th class="num">Result</th></tr>
        <tr><td>Alerts answered</td><td class="num">{{ $a['response']['answered'] }} of {{ $a['total'] }}</td></tr>
        <tr><td>Typical (median) time to answer</td><td class="num">{{ $dur($a['response']['median']) }}</td></tr>
        <tr><td>9 in 10 answered within</td><td class="num">{{ $dur($a['response']['p90']) }}</td></tr>
        <tr><td>Answered within {{ $limit }} minutes (before escalation)</td><td class="num">{{ $a['response']['within'] }} ({{ round($a['response']['within'] / $a['total'] * 100) }}%)</td></tr>
        <tr><td>Typical time from alert to closing</td><td class="num">{{ $dur($a['response']['closeMedian']) }}</td></tr>
    </table>

    <h2>By room</h2>
    <table class="grid">
        <tr><th>Room</th><th class="num">Alerts</th><th class="num">Fire alerts</th><th class="num">Early warnings</th><th class="num">False alarms</th></tr>
        @foreach($a['rooms'] as $room)
            <tr><td>{{ $room['room'] }}</td><td class="num">{{ $room['alerts'] }}</td><td class="num">{{ $room['fires'] }}</td><td class="num">{{ $room['warnings'] }}</td><td class="num {{ ($room['falseRate'] ?? 0) >= 50 ? 'warn' : '' }}">{{ $room['falseRate'] === null ? 'None closed' : $room['falseRate'].'% ('.$room['falseAlarms'].' of '.$room['judged'].')' }}</td></tr>
        @endforeach
    </table>

    <h2>Who answered first</h2>
    @if($a['people'])
        <table class="grid">
            <tr><th>Person</th><th class="num">Alerts answered first</th><th class="num">Typical time</th></tr>
            @foreach($a['people'] as $person)<tr><td>{{ $person['name'] }}</td><td class="num">{{ $person['answered'] }}</td><td class="num">{{ $dur($person['median']) }}</td></tr>@endforeach
        </table>
    @else<p class="muted">Nobody answered an alert in this period.</p>@endif

    <h2>Sensors that alert most</h2>
    <table class="grid">
        <tr><th>Sensor</th><th>Room</th><th class="num">Alerts</th><th>Mostly</th></tr>
        @foreach($a['sensors'] as $sensor)<tr><td>{{ $sensor['code'] }}</td><td>{{ $sensor['room'] ?? '--' }}</td><td class="num">{{ $sensor['alerts'] }}</td><td>{{ implode(', ', $sensor['types']) }}</td></tr>@endforeach
    </table>

    @php($heat = $a['heatmap'])
    <div style="page-break-inside: avoid">
    <h2>When alerts happen</h2>
    <p class="muted">Number of alerts by day and hour. @if($heat['busiest'])Busiest: {{ $heat['busiest']['day'] }} {{ sprintf('%02d:00', $heat['busiest']['hour']) }} ({{ $heat['busiest']['count'] }}).@endif</p>
    <table class="heat">
        <tr><th></th>@for($hour = 0; $hour < 24; $hour++)<th>{{ sprintf('%02d', $hour) }}</th>@endfor</tr>
        @foreach($heat['cells'] as $day => $hours)
            <tr><td class="day">{{ \App\Services\AlertAnalytics::DAYS[$day] }}</td>@foreach($hours as $count)@php($shade = $count ? (int) round(235 - 150 * $count / max(1, $heat['max'])) : 248)<td style="background: rgb({{ $shade }}, {{ $shade }}, {{ min(255, $shade + 30) }}); color: {{ $shade < 160 ? '#fff' : '#334155' }}">{{ $count ?: '' }}</td>@endforeach</tr>
        @endforeach
    </table>
    </div>
@endif
</body>
</html>
