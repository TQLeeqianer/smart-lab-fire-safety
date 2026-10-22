@props(['chart', 'title', 'kind'])
<figure class="history-chart history-chart--{{ $kind }}">
    <figcaption><strong>{{ $title }}</strong><span><i class="history-chart__key is-line"></i>Reading <i class="history-chart__key is-limit"></i>{{ ($chart['trial'] ?? null) ? 'Now' : 'Alarm level' }} {{ $chart['limit']['label'] }}@if($chart['trial'] ?? null) <i class="history-chart__key is-trial"></i>Trying {{ $chart['trial']['label'] }}@endif</span></figcaption>
    <svg viewBox="0 0 {{ \App\Support\SensorHistoryChart::WIDTH }} {{ \App\Support\SensorHistoryChart::HEIGHT }}" role="img" aria-label="{{ $title }} over time">
        @foreach($chart['grid'] as $line)<line class="history-chart__grid" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $line['y'] }}" y2="{{ $line['y'] }}"/><text class="history-chart__axis" x="{{ $chart['left'] - 8 }}" y="{{ $line['y'] + 4 }}" text-anchor="end">{{ $line['label'] }}</text>@endforeach
        @foreach($chart['ticks'] as $tick)<text class="history-chart__axis" x="{{ $tick['x'] }}" y="{{ $chart['bottom'] + 20 }}" text-anchor="{{ $loop->first ? 'start' : ($loop->last ? 'end' : 'middle') }}">{{ $tick['label'] }}</text>@endforeach
        @foreach($chart['flames'] as $flame)<rect class="history-chart__flame" x="{{ $flame['x'] }}" y="{{ $chart['top'] }}" width="{{ $flame['width'] }}" height="{{ $chart['bottom'] - $chart['top'] }}"/>@endforeach
        <line class="history-chart__limit" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $chart['limit']['y'] }}" y2="{{ $chart['limit']['y'] }}"/>
        @if($chart['trial'] ?? null)<line class="history-chart__trial" x1="{{ $chart['left'] }}" x2="{{ $chart['right'] }}" y1="{{ $chart['trial']['y'] }}" y2="{{ $chart['trial']['y'] }}"/>@endif
        @foreach($chart['markers'] as $marker)<g class="history-chart__marker is-{{ $marker['tone'] }}"><line x1="{{ $marker['x'] }}" x2="{{ $marker['x'] }}" y1="{{ $chart['top'] }}" y2="{{ $chart['bottom'] }}"/><circle cx="{{ $marker['x'] }}" cy="{{ $chart['top'] }}" r="4"/><title>{{ $marker['label'] }} · {{ $marker['at']->local()->format('d M H:i:s') }}</title></g>@endforeach
        @if($chart['path'])<path class="history-chart__line" d="{{ $chart['path'] }}"/>@endif
        @foreach($chart['hover'] as $slot)<rect class="history-chart__hover" x="{{ $slot['x'] }}" y="{{ $chart['top'] }}" width="{{ $slot['width'] }}" height="{{ $chart['bottom'] - $chart['top'] }}"><title>{{ $slot['label'] }}</title></rect>@endforeach
    </svg>
</figure>
