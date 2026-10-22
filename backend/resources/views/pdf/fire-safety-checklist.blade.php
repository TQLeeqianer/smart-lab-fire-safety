<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Fire safety checklist</title>
<style>
    @page { margin: 28px 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 9.5px; line-height: 1.45; }
    h1 { margin: 0; font-size: 20px; }
    h2 { margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 12.5px; color: #0f172a; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; text-align: left; vertical-align: top; }
    .grid th, .grid td { border: 1px solid #e2e8f0; }
    .grid th { background: #f1f5f9; }
    .head td { padding: 0; vertical-align: bottom; }
    .brand { color: #2563eb; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .muted { color: #64748b; font-weight: normal; }
    .score { font-size: 26px; font-weight: bold; }
    .ok { color: #15803d; font-weight: bold; }
    .warn { color: #b45309; font-weight: bold; }
    .risk { color: #b91c1c; font-weight: bold; }
    .num { text-align: right; white-space: nowrap; }
    .sign td { padding-top: 28px; width: 33%; }
    .sign span { display: block; border-top: 1px solid #94a3b8; padding-top: 3px; color: #64748b; margin-right: 18px; }
    .foot { position: fixed; bottom: -26px; left: 0; right: 0; color: #94a3b8; font-size: 8px; }
</style>
</head>
<body>
@php($tone = $summary['score'] >= 90 ? 'ok' : ($summary['score'] >= 70 ? 'warn' : 'risk'))
<div class="foot">SafeLab Sentinel fire safety checklist &middot; generated {{ $generatedAt->local()->format('d M Y, H:i') }}@if($generatedBy) by {{ $generatedBy }}@endif &middot; a readiness guide from the records kept in the system, not an official BOMBA certificate</div>

<table class="head"><tr>
    <td><div class="brand">SAFELAB SENTINEL</div><h1>Fire safety checklist</h1></td>
    <td style="text-align:right"><span class="score {{ $tone }}">{{ $summary['score'] }}%</span><br><span class="{{ $tone }}">{{ $summary['label'] }}</span></td>
</tr></table>

<h2>Inspection readiness</h2>
<table class="grid">
    <tr><th>Rule</th><th class="num">Result</th><th style="width:12%">Status</th></tr>
    @foreach($summary['rules'] as $rule)
        @php($ruleOk = $rule['total'] === 0 || $rule['passed'] === $rule['total'])
        <tr><td>{{ $rule['label'] }}</td><td class="num">{{ $rule['total'] === 0 ? 'None yet' : $rule['passed'].' of '.$rule['total'] }}</td><td class="{{ $ruleOk ? 'ok' : 'risk' }}">{{ $ruleOk ? 'Pass' : 'Fix' }}</td></tr>
    @endforeach
</table>

@if($summary['todo'])
    <h2>To fix</h2>
    <table class="grid">
        @foreach($summary['todo'] as $todo)<tr><td style="width:4%">{{ $loop->iteration }}</td><td>{{ $todo['text'] }}</td></tr>@endforeach
    </table>
@endif

<h2>Fire safety equipment</h2>
<table class="grid">
    <tr><th>Equipment</th><th>Room</th><th>Last check</th><th>Monthly check</th><th>Service date</th></tr>
    @forelse($equipment as $item)
        <tr>
            <td>{{ $item['name'] }}<br><span class="muted">{{ $item['extinguisher'] ? 'Extinguisher' : ($item['asset']->assetType?->name ?? 'Safety equipment') }}</span></td>
            <td>{{ $item['room'] }}</td>
            <td>{{ $item['check'] ? $item['check']->checked_at->local()->format('d M Y').' by '.($item['check']->checker?->full_name ?? 'unknown') : 'Never' }}</td>
            <td class="{{ $item['monthly'] === 'ok' ? 'ok' : 'risk' }}">{{ ucfirst($item['monthlyText']) }}@if($item['problems'])<br><span class="muted">{{ implode('; ', $item['problems']) }}</span>@endif</td>
            <td class="{{ match ($item['service']) { 'ok', 'n/a' => 'ok', 'soon', 'missing' => 'warn', default => 'risk' } }}">{{ $item['extinguisher'] ? ucfirst($item['serviceText']) : 'Not needed' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">No fire safety equipment recorded.</td></tr>
    @endforelse
</table>

<h2>Checks in the last 3 months</h2>
@if($checks->isNotEmpty())
    <table class="grid">
        <tr><th>When</th><th>Equipment</th><th>Checked by</th><th>Result</th><th>Notes</th></tr>
        @foreach($checks as $check)
            <tr><td>{{ $check->checked_at->local()->format('d M Y, H:i') }}</td><td>{{ $check->asset?->asset_name ?? 'Removed item' }}</td><td>{{ $check->checker?->full_name ?? 'Unknown' }}</td><td class="{{ $check->passed ? 'ok' : 'risk' }}">{{ $check->passed ? 'All fine' : count($check->failed_items ?? []).' problem(s)' }}</td><td>{{ $check->notes ?? '' }}</td></tr>
        @endforeach
    </table>
@else
    <p class="muted">No checks recorded in the last 3 months.</p>
@endif

<p style="margin-top:10px">Last fire drill: {{ $summary['lastDrill']?->completed_at?->local()->format('d M Y') ?? 'none recorded' }}.</p>

<h2>Sign-off</h2>
<table class="sign"><tr><td><span>Safety officer (name and signature)</span></td><td><span>BOMBA officer</span></td><td><span>Date</span></td></tr></table>
</body>
</html>
