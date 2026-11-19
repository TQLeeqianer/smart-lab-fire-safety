@php($rt = $responseTimes)
@php($fmt = fn (?int $seconds) => \App\Services\ResponseTimeReport::format($seconds))
<section class="alert-analytics response-times" data-help="response-times" aria-labelledby="response-times-heading">
    <header><span><i data-lucide="timer"></i></span><div><h2 id="response-times-heading">How fast the system responds</h2><p>Seconds from the sensor taking the reading to each step, measured automatically for every sensor alert. The web pages and the app check every 5 seconds, so part of their time is waiting for the next check.</p></div></header>
    @if($rt['total'] === 0)
        <p class="apple-empty-state">No alerts from sensors in this period.</p>
    @else
        {{-- The same numbers as the table below, drawn: machine steps take seconds, people take minutes, so each
             group gets its own scale. Dot = typical (median), bar = fastest to slowest. --}}
        @php($stagesByKey = collect($rt['stages'])->keyBy('key'))
        @php($responding = $stagesByKey->get('responding'))
        @if($responding && $responding['median'] !== null)
            <p class="ml-rt-headline"><b>{{ $fmt($responding['median']) }}</b><span>typical time from the sensor reading to someone pressing I'm responding &middot; {{ $responding['measured'] }} of {{ $rt['total'] }} {{ str('alert')->plural($rt['total']) }} measured</span></p>
        @endif
        <div class="ml-rt-groups">
            @foreach(['The system' => ['upload', 'web', 'app', 'telegram'], 'People' => ['responding', 'closed']] as $groupTitle => $groupKeys)
                @php($groupStages = collect($groupKeys)->map(fn (string $key) => $stagesByKey->get($key))->filter())
                @php($scale = max($loop->first ? 5 : 60, (int) $groupStages->max('slowest')))
                <section class="ml-rt-group" aria-label="{{ $groupTitle }}">
                    <h3>{{ $groupTitle }}</h3>
                    <p>From the sensor reading. Dot: typical. Bar: fastest to slowest. Scale 0 to {{ $fmt($scale) }}.</p>
                    @foreach($groupStages as $stage)
                        <div class="ml-rt-row">
                            <span>{{ $stage['label'] }}</span>
                            @if($stage['median'] === null)
                                <span class="ml-rt-track is-empty">Not measured yet</span><b>--</b>
                            @else
                                <span class="ml-rt-track" role="img" aria-label="{{ $stage['label'] }}: typical {{ $fmt($stage['median']) }}, fastest {{ $fmt($stage['fastest']) }}, slowest {{ $fmt($stage['slowest']) }}"><span class="ml-rt-range" style="left: {{ round($stage['fastest'] / $scale * 100, 1) }}%; width: {{ max(1, round(($stage['slowest'] - $stage['fastest']) / $scale * 100, 1)) }}%"></span><span class="ml-rt-dot" style="left: {{ round($stage['median'] / $scale * 100, 1) }}%"></span></span>
                                <b>{{ $fmt($stage['median']) }}</b>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endforeach
        </div>
        <div class="apple-table-scroll">
            <table class="alert-analytics__table">
                <thead><tr><th>Step</th><th class="num">Typical (median)</th><th class="num">Fastest</th><th class="num">Slowest</th><th class="num">Alerts measured</th></tr></thead>
                <tbody>
                    @foreach($rt['stages'] as $stage)
                        <tr>
                            <td>{{ $stage['label'] }}<small>{{ $stage['hint'] }}</small></td>
                            <td class="num">{{ $fmt($stage['median']) }}</td>
                            <td class="num">{{ $fmt($stage['fastest']) }}</td>
                            <td class="num">{{ $fmt($stage['slowest']) }}</td>
                            <td class="num">{{ $stage['measured'] }} of {{ $rt['total'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <h3>Latest {{ count($rt['recent']) }} {{ str('alert')->plural(count($rt['recent'])) }}</h3>
        <div class="apple-table-scroll">
            <table class="alert-analytics__table">
                <thead><tr><th>Detected</th><th>Alert</th>@foreach($rt['stages'] as $stage)<th class="num">{{ $stage['label'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($rt['recent'] as $row)
                        <tr>
                            <td>{{ $row['alert']->triggered_at->local()->format('d M, H:i:s') }}</td>
                            <td>{{ $row['alert']->alert_type }}<small>{{ $row['alert']->sensorNode?->area?->name ?? $row['alert']->sensorNode?->node_code }}</small></td>
                            @foreach($rt['stages'] as $stage)<td class="num">{{ $fmt($row['seconds'][$stage['key']]) }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="alert-analytics__muted">"--" means the step has not happened yet, or the alert came before these times were recorded. Telegram stays empty until Telegram is set up in Settings.</p>
    @endif
    <p><a class="apple-filter-button" href="{{ route('admin.reports.export.response-times', $exportParameters) }}"><i data-lucide="sheet"></i>Response times CSV</a></p>
</section>
