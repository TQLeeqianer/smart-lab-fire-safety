<?php

namespace App\Services;

use App\Models\AlertEvent;

class AlertEscalationService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly TelegramNotificationService $telegram,
    ) {}

    public function escalateOutstandingAlerts(): int
    {
        $alerts = AlertEvent::query()
            ->where('alert_status', 'New')
            ->whereNull('escalated_at')
            ->where('triggered_at', '<=', now()->subMinutes(5))
            ->get();
        $alerts->each(function (AlertEvent $alert): void {
            $alert->update(['escalated_at' => now()]);
            $this->activityLogger->record('alert.escalated', $alert, ['reason' => 'No acknowledgement after five minutes']);
            $this->telegram->send($alert, true);
        });

        return $alerts->count();
    }
}
