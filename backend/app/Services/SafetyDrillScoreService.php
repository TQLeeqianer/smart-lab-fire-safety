<?php

namespace App\Services;

use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;

class SafetyDrillScoreService
{
    public const LABEL = 'Training metric — not a safety certification';

    /** @return array<string, mixed> */
    public function calculate(SafetyDrill $drill): array
    {
        $drill->loadMissing(['alertEvent.acknowledgements', 'alertEvent.notifications', 'tasks', 'taskEvents']);
        $profile = $drill->training_profile_snapshot;
        $acknowledgementTarget = (int) ($profile['acknowledgement_target_seconds'] ?? 60);
        $responseTarget = (int) ($profile['response_start_target_seconds'] ?? 120);
        $acknowledgement = $drill->alertEvent?->acknowledgements->sortBy('acknowledged_at')->first();
        $acknowledgementSeconds = $acknowledgement && $drill->alertEvent?->triggered_at
            ? max(0, $acknowledgement->acknowledged_at->timestamp - $drill->alertEvent->triggered_at->timestamp)
            : null;
        $responseEvent = $drill->taskEvents
            ->where('new_status', SafetyDrillTask::STATUS_IN_PROGRESS)
            ->filter(fn ($event): bool => (bool) $event->task?->required)
            ->sortBy('occurred_at')
            ->first();
        $responseSeconds = $responseEvent && $drill->started_at
            ? max(0, $responseEvent->occurred_at->timestamp - $drill->started_at->timestamp)
            : null;
        $requiredTasks = $drill->tasks->where('required', true);
        $completedTasks = $requiredTasks->where('status', SafetyDrillTask::STATUS_COMPLETED)->count();
        $taskPoints = $requiredTasks->isEmpty()
            ? 0
            : (int) round(35 * $completedTasks / $requiredTasks->count());
        $sentNotification = $drill->alertEvent?->notifications
            ->where('message_status', 'sent')
            ->sortBy('sent_at')
            ->first();
        $hasResolution = filled(trim((string) $drill->resolution_outcome))
            && filled(trim((string) $drill->resolution_remarks));

        $dimensions = [
            $this->dimension('acknowledgement', 'Alert acknowledgement', 25, "Within {$acknowledgementTarget} seconds", $acknowledgementSeconds, $acknowledgementSeconds !== null && $acknowledgementSeconds <= $acknowledgementTarget ? 25 : 0, $acknowledgement ? 'ACK-'.$acknowledgement->id : null, $acknowledgementSeconds === null ? 'No acknowledgement evidence was recorded.' : ($acknowledgementSeconds > $acknowledgementTarget ? 'Acknowledgement exceeded the snapshotted target.' : null)),
            $this->dimension('response_started', 'Response started', 20, "Within {$responseTarget} seconds", $responseSeconds, $responseSeconds !== null && $responseSeconds <= $responseTarget ? 20 : 0, $responseEvent ? 'TASK-EVENT-'.$responseEvent->id : null, $responseSeconds === null ? 'No required task entered In Progress.' : ($responseSeconds > $responseTarget ? 'Response start exceeded the snapshotted target.' : null)),
            $this->dimension('required_tasks', 'Required tasks', 35, 'Complete every required task', "{$completedTasks} / {$requiredTasks->count()} completed", $taskPoints, $requiredTasks->isEmpty() ? null : 'DRILL-TASKS-'.$drill->id, $completedTasks < $requiredTasks->count() ? ($requiredTasks->count() - $completedTasks).' required task(s) were not completed.' : null),
            $this->dimension('notification_delivery', 'Notification delivery', 10, 'At least one sent delivery', $sentNotification ? 'Sent' : null, $sentNotification ? 10 : 0, $sentNotification ? 'LOG-'.$sentNotification->id : null, $sentNotification ? null : 'No successful notification delivery was recorded.'),
            $this->dimension('resolution_evidence', 'Resolution evidence', 10, 'Final outcome and non-empty remarks', $hasResolution ? 'Outcome and remarks recorded' : null, $hasResolution ? 10 : 0, $hasResolution ? 'DRILL-'.$drill->id : null, $hasResolution ? null : 'Final outcome and remarks are incomplete.'),
        ];

        return [
            'version' => 1,
            'label' => self::LABEL,
            'training_profile' => $profile,
            'dimensions' => $dimensions,
            'total' => collect($dimensions)->sum('points'),
            'generated_at' => now(config('app.operational_timezone'))->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function dimension(string $key, string $name, int $weight, string $target, mixed $actual, int $points, ?string $evidenceReference, ?string $gap): array
    {
        return [
            ...compact('key', 'name', 'weight', 'target', 'actual', 'points', 'gap'),
            'evidence_reference' => $evidenceReference,
        ];
    }
}
