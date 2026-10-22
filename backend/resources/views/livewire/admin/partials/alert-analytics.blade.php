@php($a = $analytics)
@php($dur = fn (?int $seconds) => $seconds === null ? '--' : \App\Services\EarlyWarningImpact::duration($seconds))
<section class="alert-analytics" data-help="alert-analytics" aria-labelledby="alert-analytics-heading">
    <header><span><i data-lucide="chart-no-axes-column"></i></span><div><h2 id="alert-analytics-heading">How alerts were handled</h2><p>How fast people answered, which rooms raise false alarms and when alerts tend to happen. Sensor offline alerts are left out.</p></div></header>
    @if($a['total'] === 0)
        <p class="apple-empty-state">No alerts from sensors in this period.</p>
    @else
        @php($limit = \App\Services\AlertEscalationService::ESCALATE_AFTER_MINUTES)
        <dl class="early-warning__stats alert-analytics__stats">
            <div><dt>Typical time to answer</dt><dd>{{ $dur($a['response']['median']) }}</dd><small>Median of {{ $a['response']['answered'] }} answered {{ str('alert')->plural($a['response']['answered']) }}</small></div>
            <div><dt>9 in 10 answered within</dt><dd>{{ $dur($a['response']['p90']) }}</dd><small>{{ $a['response']['unanswered'] }} never answered</small></div>
            <div><dt>Answered within {{ $limit }} min</dt><dd>{{ $a['total'] ? round($a['response']['within'] / $a['total'] * 100).'%' : '--' }}</dd><small>{{ $a['response']['within'] }} of {{ $a['total'] }}; later ones are escalated</small></div>
            <div><dt>Typical time to close</dt><dd>{{ $dur($a['response']['closeMedian']) }}</dd><small>From the alert to someone closing it</small></div>
        </dl>

        @php($trendMax = max(1, collect($a['trend']['points'])->max('alerts')))
        <figure class="alert-analytics__trend" aria-labelledby="trend-caption">
            <figcaption id="trend-caption"><b>Alerts per {{ $a['trend']['unit'] }}</b><span class="alert-analytics__legend"><i class="is-fire"></i>Fire alerts <i class="is-other"></i>Other alerts</span></figcaption>
            <div class="alert-analytics__bars" style="--bars: {{ count($a['trend']['points']) }}" role="img" aria-label="Alerts per {{ $a['trend']['unit'] }}; the table below has the numbers by room">
                @foreach($a['trend']['points'] as $point)
                    <div class="alert-analytics__bar" title="{{ $point['label'] }}: {{ $point['alerts'] }} {{ str('alert')->plural($point['alerts']) }}, {{ $point['fires'] }} fire">
                        @if($point['alerts'] > $point['fires'])<span class="is-other" style="height: {{ ($point['alerts'] - $point['fires']) / $trendMax * 100 }}%"></span>@endif
                        @if($point['fires'])<span class="is-fire" style="height: {{ $point['fires'] / $trendMax * 100 }}%"></span>@endif
                    </div>
                @endforeach
            </div>
            <div class="alert-analytics__axis"><span>{{ $a['trend']['points'][0]['label'] ?? '' }}</span><span>Most in one {{ $a['trend']['unit'] }}: {{ $trendMax }}</span><span>{{ end($a['trend']['points'])['label'] ?? '' }}</span></div>
        </figure>

        <div class="alert-analytics__pair">
            <div>
                <h3>By room</h3>
                <table class="alert-analytics__table">
                    <thead><tr><th>Room</th><th class="num">Alerts</th><th class="num">Fire</th><th>False alarms</th></tr></thead>
                    <tbody>
                        @foreach($a['rooms'] as $room)
                            <tr>
                                <td>{{ $room['room'] }}@if($room['warnings'])<small>{{ $room['warnings'] }} early {{ str('warning')->plural($room['warnings']) }}</small>@endif</td>
                                <td class="num">{{ $room['alerts'] }}</td>
                                <td class="num">{{ $room['fires'] }}</td>
                                <td>@if($room['falseRate'] === null)<span class="alert-analytics__muted">None closed yet</span>@else<span class="alert-analytics__rate {{ $room['falseRate'] >= 50 ? 'is-high' : '' }}"><i style="width: {{ $room['falseRate'] }}%"></i></span>{{ $room['falseRate'] }}% <small>{{ $room['falseAlarms'] }} of {{ $room['judged'] }} closed</small>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if(collect($a['rooms'])->contains(fn ($room) => ($room['falseRate'] ?? 0) >= 50))<p class="alert-analytics__hint">Half or more of the alerts closed in these rooms were false alarms. Check where the sensor sits (near a kettle, oven or door?) or raise its alarm level in Sensor policy.</p>@endif
            </div>
            <div>
                <h3>Who answered</h3>
                <table class="alert-analytics__table">
                    <thead><tr><th>Person</th><th class="num">Answered first</th><th class="num">Typical time</th></tr></thead>
                    <tbody>
                        @forelse($a['people'] as $person)
                            <tr><td>{{ $person['name'] }}</td><td class="num">{{ $person['answered'] }}</td><td class="num">{{ $dur($person['median']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="alert-analytics__muted">Nobody answered an alert in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                <h3>Sensors that alert most</h3>
                <ol class="alert-analytics__sensors">
                    @foreach($a['sensors'] as $sensor)
                        <li><b>{{ $sensor['code'] }}@if($sensor['room'])<small>{{ $sensor['room'] }}</small>@endif</b><span>{{ $sensor['alerts'] }} {{ str('alert')->plural($sensor['alerts']) }}, mostly {{ implode(' and ', $sensor['types']) }}</span></li>
                    @endforeach
                </ol>
            </div>
        </div>

        @php($heat = $a['heatmap'])
        <figure class="alert-analytics__heat">
            <figcaption><b>When alerts happen</b> <span class="alert-analytics__muted">Malaysia time. Darker means more alerts.@if($heat['busiest']) Busiest: {{ $heat['busiest']['day'] }} {{ sprintf('%02d:00', $heat['busiest']['hour']) }} to {{ sprintf('%02d:00', ($heat['busiest']['hour'] + 1) % 24) }} ({{ $heat['busiest']['count'] }}).@endif</span></figcaption>
            <div class="alert-analytics__heat-scroll">
                <div class="alert-analytics__grid" role="table" aria-label="Alerts by day and hour">
                    <span></span>@for($hour = 0; $hour < 24; $hour++)<span class="alert-analytics__hour" role="columnheader">{{ $hour % 3 === 0 ? sprintf('%02d', $hour) : '' }}</span>@endfor
                    @foreach($heat['cells'] as $day => $hours)
                        <span class="alert-analytics__day" role="rowheader">{{ \App\Services\AlertAnalytics::DAYS[$day] }}</span>
                        @foreach($hours as $hour => $count)
                            <span class="alert-analytics__cell" role="cell" style="--level: {{ $count ? 0.18 + 0.82 * $count / max(1, $heat['max']) : 0 }}" title="{{ \App\Services\AlertAnalytics::DAYS[$day] }} {{ sprintf('%02d:00', $hour) }}: {{ $count }} {{ str('alert')->plural($count) }}"><span class="sr-only">{{ $count }}</span></span>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </figure>
    @endif
</section>
