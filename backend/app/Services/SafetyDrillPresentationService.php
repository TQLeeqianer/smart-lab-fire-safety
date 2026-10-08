<?php

namespace App\Services;

use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;

class SafetyDrillPresentationService
{
    /** @return array<string, mixed> */
    public function forDrill(SafetyDrill $drill): array
    {
        $drill->loadMissing(['area', 'alertEvent.notifications', 'tasks.assignee']);
        $requiredTasks = $drill->tasks->where('required', true);
        $terminalStatuses = [
            SafetyDrillTask::STATUS_COMPLETED,
            SafetyDrillTask::STATUS_SKIPPED,
            SafetyDrillTask::STATUS_UNABLE,
        ];
        $terminal = $requiredTasks->whereIn('status', $terminalStatuses)->count();
        $elapsedSeconds = $this->elapsedSeconds($drill);

        return [
            'id' => $drill->id,
            'reference' => $drill->reference,
            'alert_id' => $drill->alert_event_id,
            'alert_reference' => $drill->alert_event_id
                ? 'ALT-'.str_pad((string) $drill->alert_event_id, 4, '0', STR_PAD_LEFT)
                : null,
            'kind_label' => 'DRILL',
            'source_label' => strtoupper($drill->source),
            'scenario' => $drill->scenario,
            'scenario_label' => data_get($drill->scenario_snapshot, 'label', str($drill->scenario)->replace('_', ' ')->title()),
            'stage' => $drill->status,
            'elapsed_seconds' => $elapsedSeconds,
            'elapsed_label' => $this->durationLabel($elapsedSeconds),
            'progress' => [
                'terminal' => $terminal,
                'required' => $requiredTasks->count(),
            ],
            'unresolved_count' => $requiredTasks->count() - $terminal,
            'responders' => $drill->tasks
                ->pluck('assignee.full_name')
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'tasks' => $drill->tasks->sortBy('sequence')->map(fn (SafetyDrillTask $task): array => [
                'id' => $task->id,
                'sequence' => $task->sequence,
                'code' => $task->code,
                'title' => $task->title,
                'safety_note' => $task->safety_note,
                'required' => $task->required,
                'status' => $task->status,
                'assignee' => $task->assignee?->full_name,
                'started_at' => $task->started_at?->toIso8601String(),
                'completed_at' => $task->completed_at?->toIso8601String(),
                'outcome_note' => $task->outcome_note,
            ])->values()->all(),
            'delivery' => $this->delivery($drill),
        ];
    }

    private function elapsedSeconds(SafetyDrill $drill): int
    {
        if (! $drill->started_at) {
            return 0;
        }
        $endedAt = $drill->completed_at ?? $drill->cancelled_at ?? now();

        return max(0, $drill->started_at->diffInSeconds($endedAt));
    }

    private function durationLabel(int $seconds): string
    {
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $remainingSeconds = $seconds % 60;

        return $hours > 0
            ? sprintf('%02d:%02d:%02d', $hours, $minutes, $remainingSeconds)
            : sprintf('%02d:%02d', $minutes, $remainingSeconds);
    }

    /** @return array{status: string, evidence_id: ?int, detail: string, recorded_at: ?string} */
    private function delivery(SafetyDrill $drill): array
    {
        $notifications = $drill->alertEvent?->notifications ?? collect();
        if ($notifications->isEmpty()) {
            return [
                'status' => 'Unavailable',
                'evidence_id' => null,
                'detail' => 'No delivery evidence was recorded.',
                'recorded_at' => null,
            ];
        }

        $evidence = $notifications->firstWhere('message_status', 'sent')
            ?? $notifications->firstWhere('message_status', 'pending')
            ?? $notifications->firstWhere('message_status', 'failed')
            ?? $notifications->sortByDesc('id')->first();
        $evidenceStatus = ucfirst(strtolower($evidence->message_status));
        $status = strtolower($evidence->message_status) === 'sent'
            ? 'Sent'
            : 'Unavailable';

        return [
            'status' => $status,
            'evidence_id' => $evidence->id,
            'detail' => $evidence->last_error ?: "Delivery evidence recorded as {$evidenceStatus}.",
            'recorded_at' => ($evidence->sent_at ?? $evidence->created_at)?->toIso8601String(),
        ];
    }
}
