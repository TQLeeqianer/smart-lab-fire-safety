<div class="apple-directory-page sensor-history" @if($live) wire:poll.5s @endif>
    <header class="apple-page-header"><div><x-admin.breadcrumb :items="[['All sensors', auth()->user()?->hasPermission('sensor.manage') ? route('admin.sensor-nodes') : null], [$sensorNode->node_code, null]]" /><h1>{{ $sensorNode->node_code }} history</h1><p>It watches the room's temperature, smoke or gas, and flame. Below, each one over time, with the alarm levels and every alert.@if($sensorNode->area) {{ $sensorNode->area->name }}@if($sensorNode->location && $sensorNode->location !== $sensorNode->area->name) &middot; {{ $sensorNode->location }}@endif.@endif</p></div></header>
    <div class="sensor-history__controls">
        <div class="apple-log-tabs" role="tablist" aria-label="Period">@foreach($ranges as $key => [$label])<button type="button" role="tab" aria-selected="{{ $range === $key ? 'true' : 'false' }}" class="{{ $range === $key ? 'is-active' : '' }}" wire:click="setRange('{{ $key }}')">{{ $label }}</button>@endforeach</div>
        <form class="sensor-history__dates {{ $picked ? 'is-active' : '' }}" wire:submit="showDates" aria-label="Pick dates">
            <label class="admin-date-field">Date<input type="date" wire:model="from" max="{{ $today }}">@error('from')<small role="alert">{{ $message }}</small>@enderror</label>
            <label class="admin-date-field">To (optional)<input type="date" wire:model="to" max="{{ $today }}">@error('to')<small role="alert">{{ $message }}</small>@enderror</label>
            <button type="submit" class="apple-secondary-button">Show</button>
        </form>
        @php($stale = ! $latest || $latest->recorded_at->lt(now()->subMinutes(2)))
        {{-- "Live" only while readings are actually arriving; an old reading is never shown as the room now. --}}
        @if($live && ! $stale)<span class="sensor-history__live"><i></i>Live, updates every 5 seconds</span>
        @elseif($live)<span class="sensor-history__live is-stale"><i></i>Not live: {{ $latest ? 'no reading since '.$latest->recorded_at->local()->format('d M, H:i') : 'no reading yet' }}</span>@endif
    </div>
    <section class="apple-panel sensor-history__sensors">
        <h2>{{ $latest && $stale ? 'Last reading, not now' : 'What it sees now' }}</h2>
        <p @class(['sensor-history__stale' => $latest && $stale])>{{ ! $latest ? 'No reading yet, so the room is unknown.' : ($stale ? 'From '.$latest->recorded_at->local()->format('d M, H:i:s').' ('.$latest->recorded_at->diffForHumans().'). The sensor is not reporting, so the room right now is unknown.' : 'Latest reading '.$latest->recorded_at->local()->format('d M, H:i:s').'.') }}</p>
        <x-admin.node-sensors :reading="$latest" :levels="$thresholds" :stale="$latest && $stale" />
    </section>
    <section class="apple-summary-grid sensor-history__summary">
        <article><p>Latest reading</p><strong>{{ $latest ? rtrim(rtrim(number_format((float) $latest->temperature, 1), '0'), '.').' °C · '.$latest->smoke_level : '--' }}</strong><small>{{ $latest ? $latest->recorded_at->local()->format('d M, H:i:s') : 'No reading yet' }}</small></article>
        <article><p>Highest temperature</p><strong>{{ $peakTemperature !== null ? rtrim(rtrim(number_format((float) $peakTemperature, 1), '0'), '.').' °C' : '--' }}</strong><small>Alarm at {{ rtrim(rtrim(number_format((float) $thresholds['temperature_threshold'], 1), '0'), '.') }} °C</small></article>
        <article><p>Highest smoke or gas reading</p><strong>{{ $peakSmoke ?? '--' }}</strong><small>Alarm at {{ $thresholds['smoke_threshold'] }}</small></article>
        <article><p>Alerts in this period</p><strong>{{ $alerts->count() }}</strong><small>{{ number_format($readingCount) }} {{ str('reading')->plural($readingCount) }} · flame seen in {{ number_format($flameCount) }}</small></article>
    </section>
    @if($readingCount === 0)
        <section class="apple-panel sensor-history__empty"><p class="apple-empty-state">No readings {{ $periodLabel }}. @if($latest)The last reading was on {{ $latest->recorded_at->local()->format('d M Y') }}. <button type="button" class="device-sim__link" wire:click="showLastDay">Show that day</button> @endif @if($range !== '90d')<button type="button" class="device-sim__link" wire:click="setRange('90d')">Show 90 days</button>@endif Readings are kept for 90 days; alerts are kept for good (see Alerts and Reports).</p></section>
    @else
        <section class="apple-panel sensor-history__charts">
            <x-admin.history-chart :chart="$temperatureChart" title="Temperature" kind="temperature" />
            <x-admin.history-chart :chart="$smokeChart" title="Smoke or gas" kind="smoke" />
            <p class="sensor-history__legend"><span><i class="history-chart__key is-danger"></i>Alert</span><span><i class="history-chart__key is-warning"></i>Early warning</span><span><i class="history-chart__key is-flame"></i>Flame seen</span><span>A break in the line means the sensor sent nothing for a while.</span>@if(auth()->user()?->hasPermission('sensor.manage'))<a wire:navigate href="{{ route('admin.threshold-trial', ['sensor' => $sensorNode->id]) }}">Too many false alarms? Try other thresholds</a>@endif</p>
        </section>
    @endif
    @if($recentReadings->isNotEmpty())
        <section class="apple-panel sensor-history__alerts sensor-history__readings">
            <h2>Each reading{{ $readingCount > $recentReadings->count() ? ' (latest '.$recentReadings->count().' of '.number_format($readingCount).')' : '' }}</h2>
            <div class="apple-table-scroll"><table class="apple-data-table">
                <thead><tr><th>Time</th><th>Temperature</th><th>Humidity</th><th>Smoke or gas</th><th>Flame</th></tr></thead>
                <tbody>@foreach($recentReadings as $reading)<tr><td data-label="Time">{{ $reading->recorded_at->local()->format('d M, H:i:s') }}</td><td data-label="Temperature">{{ number_format((float) $reading->temperature, 1) }} °C</td><td data-label="Humidity">{{ number_format((float) $reading->humidity, 0) }}%</td><td data-label="Smoke">{{ $reading->smoke_level }}</td><td data-label="Flame">{{ $reading->flame_detected ? 'Yes' : 'No' }}</td></tr>@endforeach</tbody>
            </table></div>
        </section>
    @endif
    @if($alerts->isNotEmpty())
        <section class="apple-panel sensor-history__alerts">
            <h2>Alerts in this period</h2>
            <ol>@foreach($alerts->sortByDesc('triggered_at') as $alert)<li><span class="sensor-history__pill {{ in_array($alert->alert_type, \App\Services\HazardEvaluationService::PRE_ALARM_TYPES, true) ? 'admin-status-warning' : 'admin-status-danger' }}">{{ $alert->severity_level }}</span><a wire:navigate href="{{ route('admin.alerts', ['alert' => $alert->id, 'status' => 'All']) }}">{{ $alert->alert_type }}</a><time>{{ $alert->triggered_at->local()->format('d M, H:i:s') }}</time><small>{{ $alert->resolution_type ?: $alert->alert_status }}</small></li>@endforeach</ol>
        </section>
    @endif
</div>
