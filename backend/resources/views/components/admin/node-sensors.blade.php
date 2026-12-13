@props(['reading' => null, 'levels', 'inactive' => false, 'stale' => false])
{{--
    One sensor node carries three sensors. Each gets its own line with its latest value and what that value means, so
    the gas sensor (MQ-2) and the flame sensor are seen on their own, not hidden inside one "sensor".
--}}
@php
    $has = $reading && ! $inactive;
    $temp = $has && $reading->temperature !== null ? (float) $reading->temperature : null;
    $humidity = $has && $reading->humidity !== null ? (float) $reading->humidity : null;
    $smoke = $has && $reading->smoke_level !== null ? (int) $reading->smoke_level : null;
    $tempLimit = (float) $levels['temperature_threshold'];
    $smokeLimit = (int) $levels['smoke_threshold'];
    $fmt = fn (float $v) => rtrim(rtrim(number_format($v, 1), '0'), '.');
    $sensors = [
        [
            'name' => 'DHT22', 'what' => 'Temperature and humidity', 'icon' => 'thermometer',
            'value' => $temp !== null ? $fmt($temp).' °C'.($humidity !== null ? ' · '.$fmt($humidity).'%' : '') : '--',
            'state' => $temp === null ? ['No reading', 'is-idle'] : ($temp >= $tempLimit ? ['Above alarm level', 'is-alarm'] : ['Normal', 'is-ok']),
            'note' => 'Alarm at '.$fmt($tempLimit).' °C',
            'bar' => $temp !== null ? min(100, max(0, $temp / max(1, $tempLimit) * 100)) : null,
        ],
        [
            'name' => 'MQ-2', 'what' => 'Smoke and gas', 'icon' => 'cloud',
            'value' => $smoke !== null ? number_format($smoke) : '--',
            'state' => $smoke === null ? ['No reading', 'is-idle'] : ($smoke >= $smokeLimit ? ['Smoke or gas found', 'is-alarm'] : ($smoke >= $smokeLimit * 0.7 ? ['Rising', 'is-warn'] : ['Clear', 'is-ok'])),
            'note' => 'Alarm at '.number_format($smokeLimit).' (0 to 4095)',
            'bar' => $smoke !== null ? min(100, $smoke / max(1, $smokeLimit) * 100) : null,
        ],
        [
            'name' => 'Flame sensor', 'what' => 'Visible flame', 'icon' => 'flame',
            'value' => $has ? ($reading->flame_detected ? 'Flame seen' : 'No flame') : '--',
            'state' => ! $has ? ['No reading', 'is-idle'] : ($reading->flame_detected ? [$levels['flame_threshold'] ? 'Fire' : 'Seen, alarm off', 'is-alarm'] : ['Clear', 'is-ok']),
            'note' => $levels['flame_threshold'] ? 'Any flame raises the alarm' : 'Flame alarm is off',
            'bar' => null,
        ],
    ];
@endphp
<ul {{ $attributes->merge(['class' => 'node-sensors']) }} aria-label="Sensors on this node">
    @foreach($sensors as $sensor)
        <li class="node-sensors__item {{ $sensor['state'][1] }}">
            <i data-lucide="{{ $sensor['icon'] }}"></i>
            <div class="node-sensors__name"><b>{{ $sensor['name'] }}</b><small>{{ $sensor['what'] }}</small></div>
            <div class="node-sensors__value"><strong>{{ $sensor['value'] }}</strong><span class="node-sensors__state">{{ $stale && $sensor['state'][1] !== 'is-idle' ? 'Last reading' : $sensor['state'][0] }}</span></div>
            @if($sensor['bar'] !== null)<span class="node-sensors__bar" aria-hidden="true"><span style="width: {{ round($sensor['bar']) }}%"></span></span>@endif
            <small class="node-sensors__note">{{ $sensor['note'] }}</small>
        </li>
    @endforeach
</ul>
