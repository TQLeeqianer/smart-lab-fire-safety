<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AlertLifecycleService
{
    public function __construct(private readonly ActivityLogger $activityLogger, private readonly RollCallService $rollCalls) {}

    public function acknowledge(AlertEvent $alert, User $user, ?string $remarks): AlertEvent
    {
        return DB::transaction(function () use ($alert, $user, $remarks): AlertEvent {
            $lockedAlert = AlertEvent::query()->lockForUpdate()->findOrFail($alert->id);
            if ($lockedAlert->alert_status !== 'New') {
                throw ValidationException::withMessages(['alert' => 'Only new alerts can be acknowledged.']);
            }

            $lockedAlert->acknowledgements()->create([
                'user_id' => $user->id,
                'remarks' => $remarks,
                'acknowledged_at' => now(),
            ]);
            $lockedAlert->update(['alert_status' => 'Acknowledged']);
            $this->activityLogger->record('alert.acknowledged', $lockedAlert, ['remarks' => $remarks], $user);

            return $lockedAlert->fresh();
        });
    }

    public function resolve(AlertEvent $alert, User $user, string $resolutionType, ?string $remarks): AlertEvent
    {
        return DB::transaction(function () use ($alert, $user, $resolutionType, $remarks): AlertEvent {
            $lockedAlert = AlertEvent::query()->lockForUpdate()->findOrFail($alert->id);
            if ($lockedAlert->alert_status !== 'Acknowledged') {
                throw ValidationException::withMessages(['alert' => 'An alert must be acknowledged before resolution.']);
            }

            $lockedAlert->update([
                'alert_status' => 'Resolved',
                'resolved_at' => now(),
                'resolved_by' => $user->id,
                'resolution_type' => $resolutionType,
                'resolution_remarks' => $remarks,
            ]);
            $this->activityLogger->record('alert.'.strtolower(str_replace(' ', '_', $resolutionType)), $lockedAlert, ['remarks' => $remarks], $user);
            $this->rollCalls->endForAlert($lockedAlert, $user);

            return $lockedAlert->fresh();
        });
    }

    public function updateRemarks(AlertEvent $alert, User $user, string $remarks): AlertEvent
    {
        return DB::transaction(function () use ($alert, $user, $remarks): AlertEvent {
            $lockedAlert = AlertEvent::query()->lockForUpdate()->findOrFail($alert->id);
            if ($lockedAlert->alert_status === 'New') {
                throw ValidationException::withMessages(['alert' => 'A new alert must be acknowledged before remarks can be updated.']);
            }

            $acknowledgement = $lockedAlert->acknowledgements()->latest('acknowledged_at')->first();
            if (! $acknowledgement) {
                throw ValidationException::withMessages(['remarks' => 'No acknowledgement record is available for this alert.']);
            }

            $acknowledgement->update(['remarks' => $remarks]);
            $this->activityLogger->record('alert.remarks_updated', $lockedAlert, ['remarks' => $remarks], $user);

            return $lockedAlert->fresh();
        });
    }
}
