<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $reportName }}</title>
</head>
<body style="margin:0;background:#f5f7fb;color:#182338;font-family:Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="padding:32px 16px;background:#f5f7fb;">
    <tr><td align="center">
        <table role="presentation" width="560" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #dce3ef;">
            <tr><td style="padding:32px;">
                <p style="margin:0 0 10px;color:#0067c5;font-weight:700;">SafeLab Sentinel</p>
                <h1 style="margin:0 0 18px;font-size:26px;">{{ $reportName }}</h1>
                <p><strong>Period:</strong> {{ $periodLabel }}</p>
                <p><strong>Alerts in period:</strong> {{ $totalAlerts }}<br><strong>Still open:</strong> {{ $openAlerts }}</p>
                @if($severityCounts !== [])
                    <p>@foreach($severityCounts as $severity => $count){{ $severity }}: {{ $count }}@if(! $loop->last)<br>@endif @endforeach</p>
                @endif
                <p style="margin-bottom:0;color:#5d687b;">The full report is attached ({{ $fileName }}). Demo and drill alerts are not counted.</p>
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
