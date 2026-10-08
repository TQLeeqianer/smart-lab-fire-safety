<?php

namespace App\Console\Commands;

use App\Models\AlertEvent;
use App\Models\ScheduledReport;
use App\Models\ScheduledReportRun;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class RunScheduledReports extends Command
{
    protected $signature = 'reports:run-scheduled';

    protected $description = 'Generate due scheduled safety report artifacts';

    public function handle(): int
    {
        $today = today(config('app.operational_timezone'));
        $reports = ScheduledReport::query()->where('is_active', true)->get();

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
                $alerts = AlertEvent::query()
                    ->when($report->node_id, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
                    ->latest('triggered_at')->limit(500)->get();
                $extension = $report->format === 'excel' ? 'csv' : 'pdf';
                $path = "scheduled-reports/{$report->id}/{$today->format('Y-m-d')}-run-{$run->id}.{$extension}";
                Storage::disk('local')->put($path, $this->contents($report, $alerts));
                $run->update(['status' => 'generated', 'artifact_path' => $path, 'completed_at' => now()]);
                $report->update(['last_sent_on' => $today]);
            } catch (\Throwable $exception) {
                $run->update(['status' => 'failed', 'error_message' => $exception->getMessage(), 'completed_at' => now()]);
            }
        }

        return self::SUCCESS;
    }

    private function contents(ScheduledReport $report, $alerts): string
    {
        if ($report->format === 'excel') {
            $lines = ['Alert ID,Type,Severity,Status,Triggered At'];
            foreach ($alerts as $alert) {
                $lines[] = implode(',', [$alert->id, $alert->alert_type, $alert->severity_level, $alert->alert_status, $alert->triggered_at]);
            }

            return implode("\n", $lines);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $pdf = new Dompdf($options);
        $pdf->loadHtml('<h1>'.e($report->name).'</h1><p>Total alerts: '.$alerts->count().'</p>');
        $pdf->setPaper('A4');
        $pdf->render();

        return $pdf->output();
    }
}
