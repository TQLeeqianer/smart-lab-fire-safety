{{ $reportName }}

Period: {{ $periodLabel }}
Alerts in period: {{ $totalAlerts }}
Still open: {{ $openAlerts }}
@foreach($severityCounts as $severity => $count)
{{ $severity }}: {{ $count }}
@endforeach

The full report is attached ({{ $fileName }}). Demo and drill alerts are not counted.
