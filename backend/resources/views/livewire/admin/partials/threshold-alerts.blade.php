@php($fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.'))
@php($seconds = fn (int $value) => $value >= 120 ? round($value / 60).' min' : $value.' s')
<table class="threshold__table">
    <thead><tr><th>When</th><th>Alert</th><th>How it was closed</th><th>Highest</th><th>With these thresholds</th></tr></thead>
    <tbody>
        @foreach($items as $item)
            @php($alert = $item['alert'])
            @php($flame = $alert->alert_type === 'Flame Detected')
            <tr wire:key="trial-alert-{{ $alert->id }}">
                <td data-label="When">{{ $alert->triggered_at->local()->format('j M, H:i') }}</td>
                <td data-label="Alert"><a wire:navigate href="{{ route('admin.alerts', ['alert' => $alert->id]) }}">{{ $alert->alert_type }}</a></td>
                <td data-label="How it was closed">{{ ['false' => 'False alarm', 'real' => 'Real', 'open' => 'Not closed yet'][$item['kind']] }}</td>
                <td data-label="Highest">{{ $item['peakTemperature'] ? $fmt($item['peakTemperature']).' °C · smoke '.$item['peakSmoke'] : 'no readings' }}</td>
                <td data-label="With these thresholds">
                    @if(! $flame && ! $item['checked'])
                        <span class="threshold__verdict" title="The readings around it never reach the current thresholds">Cannot check</span>
                    @elseif($flame)
                        <span class="threshold__verdict">Still alerts (flame sensor)</span>
                    @elseif($item['stillAlerts'])
                        <span class="threshold__verdict {{ $item['kind'] === 'false' ? 'is-warn' : '' }}">Still alerts{{ $item['delaySeconds'] > 0 ? ', '.$seconds($item['delaySeconds']).' later' : '' }}</span>
                    @elseif($item['kind'] === 'false')
                        <span class="threshold__verdict is-good">Avoided</span>
                    @elseif($item['flameBackup'])
                        <span class="threshold__verdict is-warn">Only the flame sensor catches it</span>
                    @else
                        <span class="threshold__verdict is-bad">Missed</span>
                    @endif
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
