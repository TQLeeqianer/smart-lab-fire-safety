<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScheduledReport;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduledReportController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(ScheduledReport::query()->with('sensorNode')->latest()->get());
    }

    public function store(Request $request, ActivityLogger $activityLogger): JsonResponse
    {
        $report = ScheduledReport::query()->create([...$this->data($request), 'created_by' => $request->user()->id]);
        $activityLogger->record('scheduled_report.created', $report, ['frequency' => $report->frequency, 'format' => $report->format]);

        return response()->json($report, 201);
    }

    public function update(Request $request, ScheduledReport $scheduledReport, ActivityLogger $activityLogger): JsonResponse
    {
        $data = $this->data($request, true);
        $scheduledReport->update($data);
        $activityLogger->record('scheduled_report.updated', $scheduledReport, ['fields' => array_keys($data)]);

        return response()->json($scheduledReport->fresh('sensorNode'));
    }

    public function destroy(ScheduledReport $scheduledReport, ActivityLogger $activityLogger): JsonResponse
    {
        $activityLogger->record('scheduled_report.deleted', $scheduledReport, ['name' => $scheduledReport->name]);
        $scheduledReport->delete();

        return response()->json(status: 204);
    }

    private function data(Request $request, bool $partial = false): array
    {
        return $request->validate(['name' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'], 'frequency' => [$partial ? 'sometimes' : 'required', 'in:weekly,monthly'], 'format' => [$partial ? 'sometimes' : 'required', 'in:pdf,excel'], 'recipient_email' => [$partial ? 'sometimes' : 'required', 'email'], 'node_id' => ['nullable', 'exists:sensor_nodes,id'], 'is_active' => ['sometimes', 'boolean']]);
    }
}
