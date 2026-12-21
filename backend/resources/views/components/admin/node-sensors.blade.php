@props(['reading' => null, 'levels', 'inactive' => false, 'stale' => false])
{{--
    One sensor node carries three sensors. Each row says what it watches in plain words (temperature, smoke or gas,
    flame) and what it sees now, so a lab manager can tell a gas leak from a fire. The part names (DHT22, MQ-2) are
    kept in small print for the technician.
--}}
@php
    $has = $reading && ! $inactive;
    $temp = $has && $reading->temperature !== null ? (float) $reading->temperature : null;
    $humidity = $has && $reading->humidity !== null ? (float) $reading->humidity : null;
    $smoke = $has && $reading->smoke_level !== null ? (int) $reading->smoke_level : null;
    $flame = $has ? (bool) $reading->flame_detected : null;
    $tempLimit = (float) $levels['temperature_threshold'];
    $smokeLimit = (int) $levels['smoke_threshold'];
    $fmt = fn (float $v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
    $hot = $temp !== null && $temp >= $tempLimit;
    $smoky = $smoke !== null && $smoke >= $smokeLimit;
    $sensors = [
        [
            'name' => 'Temperature', 'icon' => 'thermometer',
            'value' => $temp !== null ? $fmt($temp).' °C' : '--',
            'state' => $temp === null ? ['No reading', 'is-idle'] : ($hot ? ['Too hot', 'is-alarm'] : ($temp >= $tempLimit * 0.85 ? ['Getting warm', 'is-warn'] : ['Normal', 'is-ok'])),
            'detail' => 'Alarm at '.$fmt($tempLimit).' °C'.($humidity !== null ? ' · humidity '.$fmt($humidity).'%' : '').' · DHT22 sensor',
            'bar' => $temp !== null ? min(100, max(0, $temp / max(1, $tempLimit) * 100)) : null,
        ],
        [
            'name' => 'Smoke or gas', 'icon' => 'cloud',
            'value' => $smoke === null ? '--' : ($smoky ? 'Detected' : ($smoke >= $smokeLimit * 0.7 ? 'Rising' : 'Clear')),
            'state' => $smoke === null ? ['No reading', 'is-idle'] : ($smoky ? ['Above alarm level', 'is-alarm'] : ($smoke >= $smokeLimit * 0.7 ? ['Near alarm level', 'is-warn'] : ['Normal', 'is-ok'])),
            'detail' => ($smoke !== null ? 'Reading '.number_format($smoke).', alarm at '.number_format($smokeLimit) : 'Alarm at '.number_format($smokeLimit)).' · MQ-2 sensor',
            'bar' => $smoke !== null ? min(100, $smoke / max(1, $smokeLimit) * 100) : null,
        ],
        [
            'name' => 'Flame', 'icon' => 'flame',
            'value' => $flame === null ? '--' : ($flame ? 'Flame seen' : 'No flame'),
            'state' => $flame === null ? ['No reading', 'is-idle'] : ($flame ? [$levels['flame_threshold'] ? 'Fire' : 'Seen, alarm off', 'is-alarm'] : ['Normal', 'is-ok']),
            'detail' => ($levels['flame_threshold'] ? 'Any flame raises the alarm' : 'Flame alarm is off').' · flame sensor',
            'bar' => null,
        ],
    ];
    // What the person looking should do, from the three together. Only for a live reading.
    $advice = ! $has || $stale ? null : match (true) {
        $flame === true => 'Flame seen: get everyone out now and call 999 (Bomba).',
        $smoky => 'Smoke or gas but no flame: it may be a leak. Open the windows, shut the gas valve, do not switch electrical equipment on or off, and keep people out.',
        $hot => 'Too hot but no smoke or flame: check the room for equipment that is overheating.',
        default => null,
    };
@endphp
<div {{ $attributes->merge(['class' => 'node-sensors-wrap']) }}>
    @if($advice)<p class="node-sensors__advice" role="alert"><i data-lucide="triangle-alert"></i>{{ $advice }}</p>@endif
    <ul class="node-sensors" aria-label="What this sensor node sees">
        @foreach($sensors as $sensor)
            {{-- An old reading keeps its number but loses its colour: it is not the room now. --}}
            <li class="node-sensors__item {{ $stale ? 'is-idle is-stale' : $sensor['state'][1] }}">
                <i data-lucide="{{ $sensor['icon'] }}"></i>
                <div class="node-sensors__name"><b>{{ $sensor['name'] }}</b></div>
                <div class="node-sensors__value"><strong>{{ $sensor['value'] }}</strong><span class="node-sensors__state">{{ $stale && $sensor['state'][1] !== 'is-idle' ? 'Old reading' : $sensor['state'][0] }}</span></div>
                @if($sensor['bar'] !== null)<span class="node-sensors__bar" aria-hidden="true"><span style="width: {{ round($sensor['bar']) }}%"></span></span>@endif
                <small class="node-sensors__note">{{ $sensor['detail'] }}</small>
            </li>
        @endforeach
    </ul>
</div>
