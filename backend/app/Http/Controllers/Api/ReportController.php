<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\DutyRoster;
use App\Models\MaintenanceTicket;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Services\AlertAnalytics;
use App\Services\AssetStatusService;
use App\Services\EarlyWarningImpact;
use App\Services\ResponseTimeReport;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function summary(AssetStatusService $assetStatus): JsonResponse
    {
        $mostFrequentAlertType = AlertEvent::query()->fromDevices()
            ->selectRaw('alert_type, count(*) as total')
            ->groupBy('alert_type')
            ->orderByDesc('total')
            ->value('alert_type');

        return response()->json([
            'total_alerts' => AlertEvent::query()->fromDevices()->count(),
            'open_alerts' => AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'most_frequent_alert_type' => $mostFrequentAlertType,
            'assets_at_risk' => $assetStatus->atRiskCount(),
        ]);
    }

    public function excel(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Node ID', 'Recorded At', 'Temperature', 'Humidity', 'Smoke Level', 'Flame Detected']);
            $this->filteredReadings($filters)->orderByDesc('recorded_at')->each(function (SensorReading $reading) use ($output): void {
                fputcsv($output, [$reading->node_id, $reading->recorded_at?->timezone(config('app.operational_timezone')), $reading->temperature, $reading->humidity, $reading->smoke_level, $reading->flame_detected ? 'Yes' : 'No']);
            });
            fclose($output);
        }, 'smart-lab-readings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function alertsCsv(Request $request): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $alerts = AlertEvent::query()->fromDevices()
            ->with(['sensorNode', 'resolver'])
            ->when($filters['node_id'] ?? null, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->triggeredBetweenOperationalDates($filters['start_date'] ?? null, $filters['end_date'] ?? null)
            ->orderByDesc('triggered_at');

        return response()->streamDownload(function () use ($alerts): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Alert ID', 'Node Code', 'Location', 'Alert Type', 'Severity', 'Status', 'Triggered At', 'Resolved At', 'Resolved By', 'Resolution Type', 'Resolution Remarks']);
            $alerts->each(function (AlertEvent $alert) use ($output): void {
                fputcsv($output, [
                    $alert->id,
                    $alert->sensorNode?->node_code,
                    $alert->sensorNode?->location,
                    $alert->alert_type,
                    $alert->severity_level,
                    $alert->alert_status,
                    $alert->triggered_at?->timezone(config('app.operational_timezone')),
                    $alert->resolved_at?->timezone(config('app.operational_timezone')),
                    $alert->resolver?->full_name,
                    $alert->resolution_type,
                    $alert->resolution_remarks,
                ]);
            });
            fclose($output);
        }, 'smart-lab-alerts.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** One row per sensor alert with the seconds each step took, for the evaluation chapter of a report. */
    public function responseTimesCsv(Request $request, ResponseTimeReport $report): StreamedResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $report->rows($filters['start_date'] ?? null, $filters['end_date'] ?? null, isset($filters['node_id']) ? (int) $filters['node_id'] : null);

        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Alert ID', 'Node Code', 'Room', 'Alert Type', 'Detected At (Malaysia time)', ...array_map(fn (array $stage) => $stage[0].' (s)', array_values(ResponseTimeReport::STAGES))]);
            $rows->each(function (array $row) use ($output): void {
                $alert = $row['alert'];
                fputcsv($output, [
                    $alert->id,
                    $alert->sensorNode?->node_code,
                    $alert->sensorNode?->area?->name,
                    $alert->alert_type,
                    $alert->triggered_at?->local()->format('Y-m-d H:i:s'),
                    ...array_values($row['seconds']),
                ]);
            });
            fclose($output);
        }, 'smart-lab-response-times.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function dutyCsv(Request $request): StreamedResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $rosters = DutyRoster::query()
            ->with(['user', 'substitute', 'attendanceEvents', 'handovers'])
            ->whereDate('shift_date', $data['date'])
            ->orderBy('start_time')
            ->get();

        return response()->streamDownload(function () use ($rosters): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Roster ID', 'Date', 'Scheduled Personnel', 'Substitute', 'Start', 'End', 'Attendance', 'Clock In', 'Clock Out', 'Alerts During Shift', 'Maintenance During Shift', 'Handover']);
            foreach ($rosters as $roster) {
                $start = $roster->startsAt()->utc();
                $end = $roster->endsAt()->utc();
                fputcsv($output, [
                    $roster->id,
                    $roster->shift_date->toDateString(),
                    $roster->user?->full_name,
                    $roster->substitute?->full_name,
                    $roster->start_time,
                    $roster->end_time,
                    $roster->attendance_status,
                    $roster->attendanceEvents->firstWhere('event_type', 'Clock In')?->occurred_at?->timezone(config('app.operational_timezone')),
                    $roster->attendanceEvents->firstWhere('event_type', 'Clock Out')?->occurred_at?->timezone(config('app.operational_timezone')),
                    AlertEvent::query()->fromDevices()->whereBetween('triggered_at', [$start, $end])->count(),
                    MaintenanceTicket::query()->whereBetween('created_at', [$start, $end])->count(),
                    $roster->handovers->pluck('notes')->implode(' | '),
                ]);
            }
            fclose($output);
        }, 'smart-lab-duty-report-'.$data['date'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function dutyPdf(Request $request): Response
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $rosters = DutyRoster::query()
            ->with(['user', 'substitute', 'attendanceEvents', 'handovers'])
            ->whereDate('shift_date', $data['date'])
            ->orderBy('start_time')
            ->get();
        $rows = $rosters->map(function (DutyRoster $roster): string {
            $clockIn = $roster->attendanceEvents->firstWhere('event_type', 'Clock In')?->occurred_at?->timezone(config('app.operational_timezone'))?->format('H:i:s') ?? '-';
            $clockOut = $roster->attendanceEvents->firstWhere('event_type', 'Clock Out')?->occurred_at?->timezone(config('app.operational_timezone'))?->format('H:i:s') ?? '-';
            $handover = e($roster->handovers->pluck('notes')->implode(' | ') ?: '-');

            return '<tr><td>'.e((string) $roster->id).'</td><td>'.e($roster->user?->full_name ?? '-').'</td><td>'.e($roster->substitute?->full_name ?? '-').'</td><td>'.e($roster->start_time.' - '.$roster->end_time).'</td><td>'.e($roster->attendance_status).'</td><td>'.e($clockIn).'</td><td>'.e($clockOut).'</td><td>'.$handover.'</td></tr>';
        })->implode('');
        $dompdf = new Dompdf;
        $dompdf->loadHtml('<style>body{font-family:DejaVu Sans,sans-serif;color:#1f2937}h1{font-size:20px}table{width:100%;border-collapse:collapse;font-size:10px}th,td{border:1px solid #cbd5e1;padding:6px;text-align:left}th{background:#eef2f7}</style><h1>Smart Lab Duty Report</h1><p>Date: '.e($data['date']).'</p><table><thead><tr><th>ID</th><th>Personnel</th><th>Substitute</th><th>Shift</th><th>Attendance</th><th>Clock In</th><th>Clock Out</th><th>Handover</th></tr></thead><tbody>'.$rows.'</tbody></table>');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="smart-lab-duty-report-'.$data['date'].'.pdf"',
        ]);
    }

    public function sensorHealthCsv(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'node_id' => ['nullable', 'integer', 'exists:sensor_nodes,id'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);
        $events = SensorHealthEvent::query()
            ->with('node')
            ->when($data['node_id'] ?? null, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->when($data['start_date'] ?? null, fn ($query, $date) => $query->where('observed_at', '>=', $this->utcBoundary($date)))
            ->when($data['end_date'] ?? null, fn ($query, $date) => $query->where('observed_at', '<', $this->utcBoundary($date, true)))
            ->orderByDesc('observed_at')
            ->get();

        return response()->streamDownload(function () use ($events): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Event ID', 'Node Code', 'Location', 'From Status', 'To Status', 'Reason', 'Observed At', 'Context']);
            foreach ($events as $event) {
                fputcsv($output, [
                    $event->id,
                    $event->node?->node_code,
                    $event->node?->location,
                    $event->from_status,
                    $event->to_status,
                    $event->reason,
                    $event->observed_at?->timezone(config('app.operational_timezone')),
                    json_encode($event->context, JSON_UNESCAPED_SLASHES),
                ]);
            }
            fclose($output);
        }, 'smart-lab-sensor-health.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(Request $request, AssetStatusService $assetStatus, EarlyWarningImpact $earlyWarning, AlertAnalytics $analytics): Response
    {
        $filters = $this->validatedFilters($request);
        $start = $filters['start_date'] ?? null;
        $end = $filters['end_date'] ?? null;
        $nodeId = $filters['node_id'] ?? null;
        $alerts = AlertEvent::query()->fromDevices()
            ->when($nodeId, fn ($query, $id) => $query->where('node_id', $id))
            ->triggeredBetweenOperationalDates($start, $end);
        $dompdf = new Dompdf;
        $dompdf->loadHtml(view('pdf.safety-report', [
            'start' => $start,
            'end' => $end,
            'node' => $nodeId ? SensorNode::query()->find($nodeId) : null,
            'totalAlerts' => (clone $alerts)->count(),
            'openAlerts' => (clone $alerts)->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'riskAssets' => $assetStatus->atRiskCount($nodeId),
            'ew' => $earlyWarning->summarize($start, $end, $nodeId),
            'a' => $analytics->summarize($start, $end, $nodeId),
            'generatedAt' => now(),
            'generatedBy' => $request->user()?->full_name,
        ])->render());
        $dompdf->setPaper('A4');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="smart-lab-summary.pdf"',
        ]);
    }

    /** @return array<string, mixed> */
    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'node_id' => ['nullable', 'integer', 'exists:sensor_nodes,id'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);
    }

    private function filteredReadings(array $filters)
    {
        return SensorReading::query()->fromDevices()
            ->when($filters['node_id'] ?? null, fn ($query, $nodeId) => $query->where('node_id', $nodeId))
            ->when($filters['start_date'] ?? null, fn ($query, $date) => $query->where('recorded_at', '>=', $this->utcBoundary($date)))
            ->when($filters['end_date'] ?? null, fn ($query, $date) => $query->where('recorded_at', '<', $this->utcBoundary($date, true)));
    }

    private function utcBoundary(string $date, bool $nextDay = false): Carbon
    {
        $boundary = Carbon::createFromFormat('Y-m-d H:i:s', $date.' 00:00:00', config('app.operational_timezone'));

        return ($nextDay ? $boundary->addDay() : $boundary)->utc();
    }
}
