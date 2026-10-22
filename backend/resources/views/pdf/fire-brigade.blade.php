<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $building->name }} fire brigade information</title>
<style>
    @page { margin: 34px 40px; }
    body { font-family: DejaVu Sans, sans-serif; color: #1f2937; font-size: 10.5px; line-height: 1.45; }
    h1 { margin: 0; font-size: 22px; }
    h2 { margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #cbd5e1; font-size: 13px; }
    p { margin: 0 0 5px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 5px 7px; border: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
    th { color: #64748b; font-weight: normal; background: #f8fafc; }
    tr { page-break-inside: avoid; }
    .brand { color: #c1121f; font-weight: bold; font-size: 10px; letter-spacing: 1px; }
    .ref { float: right; text-align: right; color: #64748b; }
    .banner { margin: 10px 0 0; padding: 8px 10px; border: 2px solid #c1121f; color: #7f1d1d; font-weight: bold; }
    .hazard { color: #9a3412; font-weight: bold; }
    .muted { color: #64748b; }
</style>
</head>
<body>
<div class="ref">Printed {{ now()->local()->format('d M Y, H:i') }}</div>
<div class="brand">FIRE BRIGADE INFORMATION &middot; MAKLUMAT UNTUK BOMBA</div>
<h1>{{ $building->name }}</h1>
@if($building->address_or_block)<p class="muted">{{ $building->address_or_block }}</p>@endif
<p class="banner">{{ $noWater->count() }} of {{ $rooms->count() }} {{ str('room')->plural($rooms->count()) }} must not be fought with water. The live page (QR code at the entrance) also shows where a fire is, who is still inside and who to call.</p>

<h2>Getting out</h2>
<table>
    <tr><th style="width: 28%">Assembly point</th><td>{{ $point?->name ?? 'Not set' }}</td></tr>
    <tr><th>Emergency exits</th><td>{{ $exits->isEmpty() ? 'Not marked on the floor plan' : $exits->map(fn ($exit) => $exit['label'].($exit['room'] ? ' (in '.$exit['room'].')' : ''))->join(', ') }}</td></tr>
    @if($plan)<tr><th>Floor plan</th><td>{{ $plan['floor'] ? $plan['floor'].' floor' : 'One floor plan' }} on the live page</td></tr>@endif
</table>

<h2>Room by room</h2>
<table>
    <tr><th style="width: 22%">Room</th><th style="width: 22%">Fighting a fire here</th><th>What is in the room</th><th style="width: 20%">Extinguishers in the room</th></tr>
    @foreach($rooms as $item)
        <tr>
            <td><b>{{ $item['room']->name }}</b>@if($item['room']->room_code)<br><span class="muted">{{ $item['room']->room_code }}@if($item['room']->floor) &middot; {{ $item['room']->floor }} floor @endif</span>@endif</td>
            <td><span class="{{ in_array($item['worst'], ['metal', 'gas', 'chemical', 'electrical'], true) ? 'hazard' : '' }}">{{ $item['recorded'] ? $item['advice']['headline'] : 'Nothing recorded' }}</span><br>Use {{ $item['advice']['extinguisher'] }}</td>
            <td>@forelse($item['advice']['hazards'] as $hazard)<p><b>{{ $hazard['label'] }}:</b> {{ implode(', ', $hazard['items']) }}@if($hazard['key'] !== 'ordinary'). {{ $hazard['advice'] }}@endif</p>@empty<span class="muted">Nothing recorded</span>@endforelse</td>
            <td>{{ $item['advice']['equipment'] ? collect($item['advice']['equipment'])->pluck('name')->join(', ') : 'None recorded' }}</td>
        </tr>
    @endforeach
</table>
<p class="muted" style="margin-top: 10px">What is in each room comes from the equipment list kept by the lab staff in SafeLab Sentinel. Emergency 999.</p>
</body>
</html>
