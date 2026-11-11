@php($rt = $responseTimes)
@php($fmt = fn (?int $seconds) => \App\Services\ResponseTimeReport::format($seconds))
<section class="alert-analytics response-times" data-help="response-times" aria-labelledby="response-times-heading">
    <header><span><i data-lucide="timer"></i></span><div><h2 id="response-times-heading">How fast the system responds</h2><p>Seconds from the sensor taking the reading to each step, measured automatically for every sensor alert. The web pages and the app check every 5 seconds, so part of their time is waiting for the next check.</p></div></header>
    @if($rt['total'] === 0)
        <p class="apple-empty-state">No alerts from sensors in this period.</p>
    @else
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
