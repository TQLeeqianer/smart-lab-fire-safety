<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A whole fire played out on one sensor for a presentation: normal readings, an early warning, a flame alert, someone
 * answering, people checking in at the assembly point and the alert being closed. Everything it makes is marked as
 * simulation, so it shows as practice and never counts in reports; no Telegram or phone messages go out.
 */
class FireDemo
{
    /** The steps in order, with what the presenter can say while each one is on screen. */
    public const STEPS = [
        'normal' => ['title' => 'All normal', 'say' => 'The sensor in the room reports temperature, smoke and flame every few seconds. Everything is in the normal range.'],
        'warning' => ['title' => 'Early warning', 'say' => 'The heat is climbing fast but is still under the alarm level. The system warns now instead of waiting for the alarm, so someone can check the room early.'],
        'fire' => ['title' => 'Fire detected', 'say' => 'The flame sensor goes off. The warning becomes a critical alert, the alert is read out loud, a roll call starts at the assembly point and the lobby screen shows which exits to use. In a real alert, Telegram and the phone app tell the duty staff; the demo sends no messages.'],
        'respond' => ['title' => 'Someone responds', 'say' => 'A duty officer acknowledges the alert, so the rest of the team knows it is being handled and it is not sent again after 5 minutes.'],
        'gather' => ['title' => 'People check in', 'say' => 'People scan the QR code at the assembly point. The roll call shows who is safe, who needs help and who on duty has not answered.'],
        'close' => ['title' => 'Fire out, alert closed', 'say' => 'The room is checked and safe, so the alert is closed with a remark and the roll call ends. The incident report PDF is ready to print.'],
    ];

    /** People who answer the practice roll call. The last one needs help. */
    private const PEOPLE = ['Aina Rahman', 'Tan Wei Jie', 'Ravi Kumar', 'Siti Nur'];

    public function __construct(
        private readonly SensorPolicyService $policy,
        private readonly AlertLifecycleService $lifecycle,
        private readonly RollCallService $rollCalls,
        private readonly ActivityLogger $activity,
    ) {}

    /** Why the demo should not run on this sensor right now, or null when it can. */
    public function blocker(?SensorNode $node): ?string
    {
        if (! $node) {
            return 'Add a sensor to a room first.';
        }
        if (AlertEvent::query()->fromDevices()->whereIn('alert_status', ['New', 'Acknowledged'])->whereIn('alert_type', RollCallService::EVACUATION_TYPES)->exists()) {
            return 'There is a real fire alert open. Close it before running the demo, so nobody mistakes one for the other.';
        }
        if (RollCall::query()->whereNull('ended_at')->where('practice', false)->exists()) {
            return 'A real roll call is running. End it on the Roll call page before running the demo.';
        }

        return null;
    }

    /** Step 1: an ordinary reading, dated a little earlier so the climb that follows has a believable rate. */
    public function normal(SensorNode $node, User $by): SensorReading
    {
        $this->activity->record('demo.started', $node, ['sensor' => $node->node_code], $by);

        return $this->reading($node, ['temperature' => 27.0, 'humidity' => 55, 'smoke_level' => 120, 'flame_detected' => false], now()->subSeconds(45));
    }

    /** Step 2: a fast climb that is still under the alarm level. */
    public function warning(SensorNode $node, SensorReading $before): AlertEvent
    {
        $thresholds = $this->policy->thresholds($node);
        $temperature = round(max((float) $before->temperature + 6, (float) $thresholds['temperature_threshold'] - 8), 1);
        $reading = $this->reading($node, ['temperature' => $temperature, 'humidity' => 52, 'smoke_level' => (int) round($thresholds['smoke_threshold'] * 0.5), 'flame_detected' => false]);
        $seconds = max(1, (int) round(abs($before->recorded_at->diffInSeconds($reading->recorded_at))));

        return $this->alert($node, $reading, 'Rapid Temperature Rise', 'Warning', ['rate_of_rise' => [
            'temperature_rise_per_minute' => round(($temperature - (float) $before->temperature) / $seconds * 60, 1),
            'from_temperature' => (float) $before->temperature,
            'over_seconds' => $seconds,
        ]]);
    }

    /** Step 3: the flame alert. It takes over from the warning, and the roll call starts by itself when the building has an assembly point. */
    public function fire(SensorNode $node, AlertEvent $warning): AlertEvent
    {
        $thresholds = $this->policy->thresholds($node);
        $reading = $this->reading($node, [
            'temperature' => round(max((float) $thresholds['temperature_threshold'] + 15, 60), 1),
            'humidity' => 40,
            'smoke_level' => (int) $thresholds['smoke_threshold'] + 250,
            'flame_detected' => true,
        ]);

        return DB::transaction(function () use ($node, $reading, $warning): AlertEvent {
            $alert = $this->alert($node, $reading, 'Flame Detected', 'Critical', ['pre_alarm' => [
                'alert_id' => $warning->id,
                'alert_type' => $warning->alert_type,
                'lead_seconds' => (int) round(abs($warning->triggered_at->diffInSeconds($reading->recorded_at))),
            ]]);
            $warning->update(['alert_status' => 'Resolved', 'resolved_at' => now(), 'resolution_type' => 'Escalated', 'resolution_remarks' => "Became Flame Detected alert #{$alert->id}."]);

            return $alert;
        });
    }

    public function respond(AlertEvent $alert, User $by): void
    {
        $this->lifecycle->acknowledge($alert, $by, 'Practice: on my way with a CO2 extinguisher.');
    }

    /** Step 5: practice answers at the assembly point, the first from the room on fire. */
    public function gather(RollCall $call, ?string $room): void
    {
        foreach (self::PEOPLE as $index => $name) {
            $this->rollCalls->checkIn($call, 'demo-'.$call->id.'-'.$index, $name, $index === 0 ? $room : null, $index === count(self::PEOPLE) - 1, null);
        }
    }

    /** Step 6: readings back to normal, the alert closed and the roll call ended. Returns the normal reading. */
    public function close(SensorNode $node, AlertEvent $alert, ?RollCall $call, User $by): SensorReading
    {
        $reading = $this->reading($node, ['temperature' => 29.0, 'humidity' => 50, 'smoke_level' => 130, 'flame_detected' => false]);
        $this->lifecycle->resolve($alert->fresh(), $by, 'Resolved', 'Practice: small fire put out with the CO2 extinguisher. Room checked and aired.');
        if ($call) {
            $this->rollCalls->end($call, $by);
        }

        return $reading;
    }

    /** Deletes what one run made, so the demo can be shown again from a clean page. */
    public function remove(array $alertIds, array $readingIds, ?int $rollCallId): void
    {
        DB::transaction(function () use ($alertIds, $readingIds, $rollCallId): void {
            // Only ever practice records, whatever ids come in.
            RollCall::query()->whereKey($rollCallId)->where('practice', true)->delete();
            AlertEvent::query()->whereKey($alertIds)->where('source', 'simulation')->delete();
            SensorReading::query()->whereKey($readingIds)->where('source', 'simulation')->delete();
        });
    }

    private function reading(SensorNode $node, array $values, $at = null): SensorReading
    {
        return $node->readings()->create([...$values, 'recorded_at' => $at ?? now(), 'received_at' => now(), 'source' => 'simulation']);
    }

    private function alert(SensorNode $node, SensorReading $reading, string $type, string $severity, array $extra): AlertEvent
    {
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $reading->id,
            'threshold_snapshot' => [...$this->policy->thresholds($node), ...$extra, 'demo' => true],
            'alert_type' => $type,
            'severity_level' => $severity,
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => $reading->recorded_at,
        ]);
        $node->assets()->when($node->floor_plan_zone_id, fn ($query, $zoneId) => $query->where('floor_plan_zone_id', $zoneId))->get()
            ->each(fn ($asset) => $alert->assetSnapshots()->create(
                $asset->only(['asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status']) + ['asset_id' => $asset->id]
            ));

        return $alert;
    }
}
