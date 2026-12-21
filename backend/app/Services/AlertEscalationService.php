<?php

namespace App\Services;

use App\Models\AlertEvent;

class AlertEscalationService
{
    /** An alert nobody has acknowledged by then pages the team again. */
    public const ESCALATE_AFTER_MINUTES = 2;

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TelegramNotificationService $telegram,
    ) {}

    public function escalateOutstandingAlerts(): int
    {
        $alerts = AlertEvent::query()
            ->fromDevices()
            ->where('alert_status', 'New')
            ->whereNull('escalated_at')
            ->where('triggered_at', '<=', now()->subMinutes(self::ESCALATE_AFTER_MINUTES))
            // A deactivated sensor stays open for review but no longer pages the team.
            ->whereHas('sensorNode', fn ($query) => $query->where('node_status', '!=', 'Inactive'))
            ->get();
        $alerts->each(function (AlertEvent $alert): void {
            $alert->update(['escalated_at' => now()]);
            $this->activityLogger->record('alert.escalated', $alert, ['reason' => 'No acknowledgement after '.self::ESCALATE_AFTER_MINUTES.' minutes']);
            $this->telegram->send($alert, true);
        });

        return $alerts->count();
    }
}
