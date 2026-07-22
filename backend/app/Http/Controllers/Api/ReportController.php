<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlertEvent;
use App\Models\Asset;
use Illuminate\Http\JsonResponse;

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
}
