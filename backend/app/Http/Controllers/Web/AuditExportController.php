<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditExportController extends Controller
{
    public function csv(Request $request, ActivityLogger $activityLogger): StreamedResponse
    {
        $filters = $request->validate(['action' => ['nullable', 'string'], 'subject_type' => ['nullable', 'string'], 'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date']]);
        $activityLogger->record('audit.exported', auth()->user(), ['filters' => $filters]);

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Timestamp', 'Actor', 'Action', 'Subject', 'Request ID', 'IP Address', 'Metadata']);
            ActivityLog::query()->with('user')->when($filters['action'] ?? null, fn ($q, $v) => $q->where('action', $v))->when($filters['subject_type'] ?? null, fn ($q, $v) => $q->where('subject_type', $v))->when($filters['start_date'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($filters['end_date'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))->oldest('created_at')->each(fn (ActivityLog $log) => fputcsv($output, [$log->created_at, $log->user?->email ?? 'System', $log->action, class_basename($log->subject_type).'#'.$log->subject_id, $log->request_id, $log->ip_address, json_encode($log->metadata)]));
            fclose($output);
        }, 'safelab-audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
