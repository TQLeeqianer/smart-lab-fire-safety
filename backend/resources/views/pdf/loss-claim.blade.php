@php($rm = fn ($value) => 'RM '.number_format((float) $value, 2))
@php($ref = $claim->reference())
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Insurance claim {{ $ref }}</title>
<style>
    @page { margin: 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10.5px; line-height: 1.45; }
    h1 { margin: 0; font-size: 22px; }
    h2 { page-break-after: avoid; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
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

<p class="muted">Laid out in the order of a Malaysian general (fire) claim form. Notice of the loss is due at once and the written claim within about 14 days of the fire{{ $claim->claimDueOn() ? ' (by '.$claim->claimDueOn()->format('d M Y').')' : '' }}.</p>

<h2>A. The insured and the policy</h2>
<table class="facts">
    @if($policy)
        <tr><th>Name of insured</th><td>{{ $policy->insured_name ?: 'not given' }}</td></tr>
        <tr><th>Insurer</th><td>{{ $policy->insurer }}@if($claim->insurer_claim_no) &middot; claim no. {{ $claim->insurer_claim_no }}@endif</td></tr>
        <tr><th>Policy number</th><td>{{ $policy->policy_number }}</td></tr>
        <tr><th>Period</th><td>{{ $policy->starts_on?->format('d M Y') ?? 'not given' }} to {{ $policy->ends_on?->format('d M Y') ?? 'not given' }}@unless($policy->covers($claim->incident_at)) <b>(does not cover the day of the fire)</b>@endunless</td></tr>
        <tr><th>Sum insured</th><td>{{ $rm($policy->sum_insured) }}@if($policy->property_value) of {{ $rm($policy->property_value) }} total value @endif</td></tr>
        <tr><th>Excess</th><td>{{ $rm($policy->excess) }}</td></tr>
    @else
        <tr><td class="muted">No insurance policy is saved in SafeLab. Add the policy details before sending.</td></tr>
    @endif
</table>

<h2>B. Particulars of the loss</h2>
<table class="facts">
    <tr><th>Location</th><td>{{ $claim->room?->name ?? 'Room removed' }}@if($claim->room?->room_code) ({{ $claim->room->room_code }})@endif @if($claim->room?->buildingName()), {{ $claim->room->buildingName() }}@endif</td></tr>
    <tr><th>Date and time</th><td>{{ $claim->incident_at?->local()->format('d M Y, H:i') ?? 'not recorded' }} (Malaysia time)</td></tr>
    <tr><th>Cause</th><td>{{ $claim->cause ?: 'not given' }}</td></tr>
    <tr><th>How it happened</th><td>{{ $claim->what_happened ?: 'not given' }}</td></tr>
    <tr><th>Anyone in the room</th><td>{{ $claim->premises_occupied === null ? 'not stated' : ($claim->premises_occupied ? 'Yes' : 'No, the room was empty') }}</td></tr>
    <tr><th>Police report</th><td>@if($claim->police_report_no){{ $claim->police_report_no }}@if($claim->police_station), {{ $claim->police_station }}@endif @else not made yet @endif</td></tr>
    <tr><th>Bomba fire report (SLKK)</th><td>@if($claim->bomba_report_no){{ $claim->bomba_report_no }}@if($claim->bomba_station), {{ $claim->bomba_station }}@endif @else not received yet @endif</td></tr>
    <tr><th>Insurer told on</th><td>{{ $claim->insurer_notified_on?->format('d M Y') ?? 'not yet' }}</td></tr>
    <tr><th>Other insurance</th><td>{{ $claim->other_insurance ?: 'None' }}</td></tr>
    <tr><th>Prepared by</th><td>{{ $claim->creator?->full_name ?? 'SafeLab' }}</td></tr>
</table>

@if($claim->alert)
<h2>C. What the sensor recorded</h2>
<table class="facts">
    <tr><th>Alarm</th><td>{{ $claim->alert->alert_type }}, {{ $claim->alert->severity_level }}, from sensor {{ $claim->alert->sensorNode?->node_code }} at {{ $claim->alert->triggered_at?->local()->format('d M Y, H:i:s') }}. Alert #{{ $claim->alert->id }}.</td></tr>
    @if($reading)<tr><th>Reading at the alarm</th><td>Temperature {{ $reading->temperature }} &deg;C, smoke {{ $reading->smoke_level }}, flame {{ $reading->flame_detected ? 'detected' : 'not detected' }}</td></tr>@endif
    <tr><th>Closed</th><td>@if($claim->alert->resolved_at){{ $claim->alert->resolved_at->local()->format('d M Y, H:i') }} by {{ $claim->alert->resolver?->full_name ?? 'staff' }}: {{ $claim->alert->resolution_type }}@else Still open @endif</td></tr>
</table>
@if($timeline !== [])
<table style="margin-top:6px">
    <tr><th>Time</th><th class="num">Temperature (&deg;C)</th><th class="num">Smoke</th><th>Flame</th></tr>
    @foreach($timeline as $row)<tr><td>{{ $row['at'] }}</td><td class="num">{{ $row['temperature'] }}</td><td class="num">{{ $row['smoke'] }}</td><td>{{ $row['flame'] ? 'Yes' : 'No' }}</td></tr>@endforeach
</table>
<p class="muted">Readings sent by the sensor every few seconds, from 10 minutes before the alarm.</p>
@endif
@endif

<h2>D. Statement of claim</h2>
<table>
    <tr><th>No.</th><th>Property lost or damaged</th><th>Condition</th><th class="num">Purchase price</th><th class="num">Amount claimed</th><th>Remarks</th></tr>
    @foreach($claim->items->where('condition', '!=', 'fine')->values() as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $item->name }}<br><span class="muted">{{ $item->kind }}@if($item->asset_code) &middot; {{ $item->asset_code }}@endif @if($item->purchase_date) &middot; bought {{ $item->purchase_date->format('M Y') }}@endif</span>@if($item->contents)<br><span class="muted">Contents: {{ $item->contents }}</span>@endif</td>
            <td>{{ \App\Models\LossClaimItem::CONDITIONS[$item->condition] ?? $item->condition }}</td>
            <td class="num">{{ $rm($item->value) }}</td>
            <td class="num">{{ $rm($item->loss()) }}</td>
            <td>{{ $item->note }}@if($item->photo_path && isset($photos[$item->id])) <span class="muted">(photo)</span>@endif</td>
        </tr>
    @endforeach
    <tr class="total"><td colspan="4">Total loss</td><td class="num">{{ $rm($totals['lost']) }}</td><td></td></tr>
</table>
@php($fine = $claim->items->where('condition', 'fine')->count())
@if($fine)<p class="muted">{{ $fine }} other item(s) in the room were checked and found fine.</p>@endif
@if($totals['checked'] < $totals['items'])<p class="muted">{{ $totals['items'] - $totals['checked'] }} item(s) not checked yet are left out of the loss.</p>@endif

<h2>E. Working out the amount</h2>
<table>
    <tr><td>Items to buy again</td><td class="num">{{ $rm($totals['rebuy']) }}</td></tr>
    <tr><td>Repairs</td><td class="num">{{ $rm($totals['repair']) }}</td></tr>
    <tr class="total"><td>Total loss</td><td class="num">{{ $rm($totals['lost']) }}</td></tr>
    @if($policy && $totals['average'] < 1)<tr><td>Average clause: sum insured {{ $rm($policy->sum_insured) }} is {{ round($totals['average'] * 100, 1) }}% of the {{ $rm($policy->property_value) }} total value, so the insurer pays that share</td><td class="num">{{ $rm($totals['after_average']) }}</td></tr>@endif
    @if($policy && $totals['capped'])<tr><td>Limited to the sum insured</td><td class="num">{{ $rm($policy->sum_insured) }}</td></tr>@endif
    @if($policy)<tr><td>Less excess</td><td class="num">- {{ $rm($totals['excess']) }}</td></tr>@endif
    <tr class="claim"><td>Amount claimed</td><td class="num">{{ $rm($totals['claim']) }}</td></tr>
</table>

<h2>F. Papers with this claim</h2>
<table>
    @foreach($readiness as $need)
        <tr><td style="width:52px">{!! $need['done'] ? '&#10003; Yes' : '<b>Missing</b>' !!}</td><td>{{ $need['label'] }}@unless($need['done'])<br><span class="muted">{{ $need['hint'] }}</span>@endunless</td></tr>
    @endforeach
</table>
@if($claim->documents->isNotEmpty())
<p style="margin-top:6px"><b>Attached files</b> (in the claim pack):</p>
<table>@foreach($claim->documentsInOrder() as $i => $document)<tr><td style="width:18px">{{ $i + 1 }}</td><td>{{ \App\Models\LossClaimDocument::KINDS[$document->kind] ?? $document->kind }}</td><td class="muted">{{ $document->original_name }}</td></tr>@endforeach</table>
@endif

@if($photos !== [])
    <h2>G. Photos</h2>
    @foreach($claim->items as $item)
        @if(isset($photos[$item->id]))<div class="photo"><p><b>{{ $item->name }}</b> &middot; {{ \App\Models\LossClaimItem::CONDITIONS[$item->condition] ?? '' }}</p><img src="{{ $photos[$item->id] }}" alt=""></div>@endif
    @endforeach
@endif

<div style="page-break-inside: avoid">
<h2>Declaration</h2>
<p>To the best of my knowledge the details above are true and complete. The items listed were in the room at the time of the fire and were checked one by one afterwards. Values are at the time of the loss and include no profit.</p>
<table class="sign"><tr><th>Name and signature</th><td></td><th>Designation</th><td></td></tr><tr><th>Date</th><td></td><th>Stamp</th><td></td></tr></table>
</div>
</body>
</html>
