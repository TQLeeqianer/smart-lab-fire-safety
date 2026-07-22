<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\SensorReading;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function summary(): JsonResponse
    {
        $mostFrequentAlertType = AlertEvent::query()
            ->selectRaw('alert_type, count(*) as total')
            ->groupBy('alert_type')
            ->orderByDesc('total')
            ->value('alert_type');

        return response()->json([
            'total_alerts' => AlertEvent::query()->count(),
            'open_alerts' => AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
            'most_frequent_alert_type' => $mostFrequentAlertType,
            'assets_at_risk' => Asset::query()->where('asset_status', 'High Risk')->count(),
        ]);
    }

    public function excel(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Node ID', 'Recorded At', 'Temperature', 'Humidity', 'Smoke Level', 'Flame Detected']);
            SensorReading::query()->orderByDesc('recorded_at')->each(function (SensorReading $reading) use ($output): void {
                fputcsv($output, [$reading->node_id, $reading->recorded_at, $reading->temperature, $reading->humidity, $reading->smoke_level, $reading->flame_detected ? 'Yes' : 'No']);
            });
            fclose($output);
        }, 'smart-lab-readings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function pdf(): Response
    {
        $totalAlerts = AlertEvent::query()->count();
        $openAlerts = AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count();
        $riskAssets = Asset::query()->where('asset_status', 'High Risk')->count();
        $dompdf = new Dompdf;
        $dompdf->loadHtml("<h1>Smart Lab Safety Report</h1><p>Total alerts: {$totalAlerts}</p><p>Open alerts: {$openAlerts}</p><p>Assets at risk: {$riskAssets}</p>");
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="smart-lab-summary.pdf"',
        ]);
    }
}
