<?php

namespace App\Console\Commands;

use App\Mail\ScheduledReportMail;
use App\Models\AlertEvent;
use App\Models\ScheduledReport;
use App\Models\ScheduledReportRun;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class RunScheduledReports extends Command
{
    protected $signature = 'reports:run-scheduled';

    protected $description = 'Generate due scheduled safety reports and email them to their recipients';

    public function handle(): int
    {
        $today = today(config('app.operational_timezone'));
        $reports = ScheduledReport::query()->with('sensorNode')->where('is_active', true)->get();

        foreach ($reports as $report) {
            if ($report->last_sent_on && ($report->frequency === 'weekly' ? $report->last_sent_on->gt($today->copy()->subDays(7)) : $report->last_sent_on->isSameMonth($today))) {
                continue;
            }

            $run = ScheduledReportRun::query()->create([
                'scheduled_report_id' => $report->id,
                'status' => 'running',
                'started_at' => now(),
            ]);
            try {
                [$start, $end] = $this->period($report, $today);
                $alerts = AlertEvent::query()
                    ->fromDevices()
                    ->with('sensorNode')
                    ->when($report->node_id, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
                    ->triggeredBetweenOperationalDates($start->toDateString(), $end->toDateString())
                    ->orderBy('triggered_at')
                    ->get();
                $periodLabel = $start->format('d M Y').' - '.$end->format('d M Y');
                $isCsv = $report->format === 'excel';
                $extension = $isCsv ? 'csv' : 'pdf';
                $path = "scheduled-reports/{$report->id}/{$start->toDateString()}-to-{$end->toDateString()}-run-{$run->id}.{$extension}";
                Storage::disk('local')->put($path, $isCsv ? $this->csv($alerts) : $this->pdf($report, $alerts, $periodLabel));
                $run->update(['artifact_path' => $path]);

                Mail::to($report->recipient_email)->send(new ScheduledReportMail(
                    reportName: $report->name,
                    periodLabel: $periodLabel,
                    totalAlerts: $alerts->count(),
                    openAlerts: $alerts->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
                    severityCounts: $alerts->countBy('severity_level')->all(),
                    artifactPath: $path,
                    fileName: str($report->name)->slug().'-'.$start->toDateString().'.'.$extension,
                    mimeType: $isCsv ? 'text/csv' : 'application/pdf',
                ));
                // The log and array mailers only preview mail, so do not claim it was emailed.
                $emailed = ! in_array(config('mail.default'), ['array', 'log'], true);
                $run->update(['status' => $emailed ? 'sent' : 'generated', 'completed_at' => now()]);
                $report->update(['last_sent_on' => $today]);
            } catch (\Throwable $exception) {
                report($exception);
                $run->update(['status' => 'failed', 'error_message' => str($exception->getMessage())->limit(1000), 'completed_at' => now()]);
            }
        }

        return self::SUCCESS;
    }

    /**
     * Weekly reports cover the seven days before today; monthly reports cover the previous calendar month.
     *
     * @return array{Carbon, Carbon}
     */
    private function period(ScheduledReport $report, Carbon $today): array
    {
        if ($report->frequency === 'weekly') {
            return [$today->copy()->subDays(7), $today->copy()->subDay()];
        }
        $previousMonth = $today->copy()->startOfMonth()->subMonth();

        return [$previousMonth, $previousMonth->copy()->endOfMonth()->startOfDay()];
    }

    /** @param Collection<int, AlertEvent> $alerts */
    private function csv(Collection $alerts): string
    {
        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['Alert ID', 'Node Code', 'Location', 'Alert Type', 'Severity', 'Status', 'Triggered At']);
        foreach ($alerts as $alert) {
            fputcsv($output, [
                $alert->id,
                $alert->sensorNode?->node_code,
                $alert->sensorNode?->location,
                $alert->alert_type,
                $alert->severity_level,
                $alert->alert_status,
                $alert->triggered_at?->local()->format('Y-m-d H:i:s'),
            ]);
        }
        rewind($output);
        $contents = stream_get_contents($output);
        fclose($output);

        return $contents;
    }

    /** @param Collection<int, AlertEvent> $alerts */
    private function pdf(ScheduledReport $report, Collection $alerts, string $periodLabel): string
    {
        $rows = $alerts->map(fn (AlertEvent $alert): string => '<tr><td>#'.$alert->id.'</td><td>'.e($alert->triggered_at?->local()->format('d M Y H:i')).'</td><td>'.e($alert->sensorNode?->node_code).'</td><td>'.e($alert->alert_type).'</td><td>'.e($alert->severity_level).'</td><td>'.e($alert->alert_status).'</td></tr>')->implode('');
        $scope = $report->sensorNode ? 'Sensor node '.e($report->sensorNode->node_code) : 'All sensor nodes';
        $open = $alerts->whereIn('alert_status', ['New', 'Acknowledged'])->count();
        $html = '<style>body{font-family:sans-serif;font-size:12px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #ccc;padding:4px;text-align:left}</style>'
            .'<h1>'.e($report->name).'</h1>'
            .'<p>Period: '.e($periodLabel).'<br>'.$scope.'</p>'
            .'<p>Alerts in period: '.$alerts->count().'<br>Still open: '.$open.'</p>'
            .($rows === '' ? '<p>No alerts were triggered in this period.</p>' : '<table><thead><tr><th>Alert</th><th>Triggered</th><th>Node</th><th>Type</th><th>Severity</th><th>Status</th></tr></thead><tbody>'.$rows.'</tbody></table>');

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml($html);
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
