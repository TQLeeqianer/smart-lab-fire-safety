@php($rm = fn ($value) => 'RM '.number_format((float) $value, 2))
@php($ref = 'CL-'.str_pad((string) $claim->id, 4, '0', STR_PAD_LEFT))
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Insurance claim {{ $ref }}</title>
<style>
    @page { margin: 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10.5px; line-height: 1.45; }
    h1 { margin: 0; font-size: 22px; }
    h2 { margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 5px 7px; border: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
    th { color: #64748b; font-weight: normal; background: #f8fafc; }
    .facts th { width: 30%; }
    .num { text-align: right; white-space: nowrap; }
    .brand { color: #0f766e; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .ref { float: right; text-align: right; color: #64748b; }
    .ref strong { display: block; color: #0f172a; font-size: 16px; }
    .total td { font-weight: bold; background: #f1f5f9; }
    .claim td { font-weight: bold; font-size: 12px; background: #ecfdf5; }
    .practice { margin: 10px 0 0; padding: 8px 10px; border: 2px solid #d97706; color: #92400e; font-weight: bold; }
    .photo { page-break-inside: avoid; margin: 0 0 12px; }
    .photo img { max-width: 100%; max-height: 300px; }
    .muted { color: #64748b; }
    .sign td { height: 44px; }
</style>
</head>
<body>
<div class="ref"><strong>{{ $ref }}</strong>Prepared {{ now()->local()->format('d M Y') }}</div>
<div class="brand">SAFELAB SENTINEL</div>
<h1>Fire insurance claim</h1>
@if($claim->alert?->source === 'simulation')<p class="practice">PRACTICE: this claim comes from a drill or the simulator, not a real fire.</p>@endif

<h2>Policy</h2>
<table class="facts">
    @if($policy)
        <tr><th>Insurer</th><td>{{ $policy->insurer }}</td></tr>
        <tr><th>Policy number</th><td>{{ $policy->policy_number }}</td></tr>
        <tr><th>Sum insured</th><td>{{ $rm($policy->sum_insured) }}</td></tr>
        <tr><th>Excess</th><td>{{ $rm($policy->excess) }}</td></tr>
        <tr><th>Period</th><td>{{ $policy->starts_on?->format('d M Y') ?? 'not given' }} to {{ $policy->ends_on?->format('d M Y') ?? 'not given' }}</td></tr>
    @else
        <tr><td class="muted">No insurance policy is saved in SafeLab. Add the policy details before sending.</td></tr>
    @endif
</table>

<h2>The incident</h2>
<table class="facts">
    <tr><th>Place</th><td>{{ $claim->room?->name ?? 'Room removed' }}@if($claim->room?->room_code) ({{ $claim->room->room_code }})@endif @if($claim->room?->buildingName()), {{ $claim->room->buildingName() }}@endif</td></tr>
    <tr><th>Date and time</th><td>{{ $claim->incident_at?->local()->format('d M Y, H:i') ?? 'not recorded' }} (Malaysia time)</td></tr>
    @if($claim->alert)
        <tr><th>Alarm</th><td>{{ $claim->alert->alert_type }}, {{ $claim->alert->severity_level }}, from sensor {{ $claim->alert->sensorNode?->node_code }}. Alert #{{ $claim->alert->id }}.</td></tr>
        <tr><th>Closed</th><td>@if($claim->alert->resolved_at){{ $claim->alert->resolved_at->local()->format('d M Y, H:i') }} by {{ $claim->alert->resolver?->full_name ?? 'staff' }}: {{ $claim->alert->resolution_type }}@else Still open @endif</td></tr>
    @endif
    @if($reading)
        <tr><th>Sensor reading at the alarm</th><td>Temperature {{ $reading->temperature }} &deg;C, smoke {{ $reading->smoke_level }}, flame {{ $reading->flame_detected ? 'detected' : 'not detected' }}, at {{ $reading->recorded_at?->local()->format('H:i:s') }}</td></tr>
    @endif
    <tr><th>Prepared by</th><td>{{ $claim->creator?->full_name ?? 'SafeLab' }}</td></tr>
</table>

<h2>Items checked after the fire</h2>
<table>
    <tr><th>Item</th><th>Condition</th><th class="num">Value</th><th class="num">Loss</th><th>Note</th></tr>
    @foreach($claim->items as $item)
        <tr>
            <td>{{ $item->name }}<br><span class="muted">{{ $item->kind }}@if($item->asset_code) &middot; {{ $item->asset_code }}@endif @if($item->purchase_date) &middot; bought {{ $item->purchase_date->format('M Y') }}@endif</span>@if($item->contents)<br><span class="muted">Contents: {{ $item->contents }}</span>@endif</td>
            <td>{{ \App\Models\LossClaimItem::CONDITIONS[$item->condition] ?? $item->condition }}</td>
            <td class="num">{{ $rm($item->value) }}</td>
            <td class="num">{{ $rm($item->loss()) }}</td>
            <td>{{ $item->note }}</td>
        </tr>
    @endforeach
    <tr class="total"><td colspan="3">To buy again</td><td class="num">{{ $rm($totals['rebuy']) }}</td><td></td></tr>
    <tr class="total"><td colspan="3">Repairs</td><td class="num">{{ $rm($totals['repair']) }}</td><td></td></tr>
    <tr class="total"><td colspan="3">Total loss</td><td class="num">{{ $rm($totals['lost']) }}</td><td></td></tr>
    @if($policy)<tr class="total"><td colspan="3">Less excess{{ $totals['capped'] ? ' (loss capped at the sum insured)' : '' }}</td><td class="num">- {{ $rm($totals['excess']) }}</td><td></td></tr>@endif
    <tr class="claim"><td colspan="3">Amount claimed</td><td class="num">{{ $rm($totals['claim']) }}</td><td></td></tr>
</table>
@if($totals['checked'] < $totals['items'])<p class="muted">{{ $totals['items'] - $totals['checked'] }} item(s) not checked yet are left out of the loss.</p>@endif

@if($photos !== [])
    <h2>Photos</h2>
    @foreach($claim->items as $item)
        @if(isset($photos[$item->id]))<div class="photo"><p><b>{{ $item->name }}</b> &middot; {{ \App\Models\LossClaimItem::CONDITIONS[$item->condition] ?? '' }}</p><img src="{{ $photos[$item->id] }}" alt=""></div>@endif
    @endforeach
@endif

<h2>Declaration</h2>
<p>The items above were in the room at the time of the fire and were checked one by one afterwards.</p>
<table class="sign"><tr><th>Name and signature</th><td></td><th>Date</th><td></td></tr></table>
</body>
</html>
