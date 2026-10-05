<?php

namespace App\Services;

use App\Models\SafetyDrill;

class SafetyDrillTemplateService
{
    /** @return array<string, array{scenario: string, label: string, tasks: list<array{sequence: int, code: string, title: string, safety_note: string, required: bool}>}> */
    public function templates(): array
    {
        return [
            SafetyDrill::SCENARIO_HIGH_TEMPERATURE => [
                'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
                'label' => 'High Temperature',
                'tasks' => [
                    $this->task(1, 'HT-ACK', 'Acknowledge the simulated alert', 'Acknowledge from the system; remain at a safe location.'),
                    $this->task(2, 'HT-ASSIGN', 'Confirm the duty responder assignment', 'Use the roster and communication tools from a safe location.'),
                    $this->task(3, 'HT-RESTRICT', 'Confirm access restriction and personnel status', 'Verify restriction and accountability status without entering the affected area.'),
                    $this->task(4, 'HT-REVIEW', 'Review temperature evidence and exposed assets', 'Review the triggering reading, threshold, zone, and nearby assets remotely.'),
                    $this->task(5, 'HT-RECORD', 'Record actions and the training outcome', 'Record simulation observations only; do not claim physical inspection evidence.'),
                ],
            ],
            SafetyDrill::SCENARIO_HIGH_SMOKE => [
                'scenario' => SafetyDrill::SCENARIO_HIGH_SMOKE,
                'label' => 'High Smoke',
                'tasks' => [
                    $this->task(1, 'HS-ACK', 'Acknowledge the simulated alert', 'Acknowledge from the system; remain at a safe location.'),
                    $this->task(2, 'HS-NOTIFY', 'Confirm the responsible duty personnel', 'Use approved communication channels from a safe location.'),
                    $this->task(3, 'HS-ACCOUNT', 'Confirm evacuation and personnel accountability status', 'Confirm reported status remotely and do not direct anyone into the affected area.'),
                    $this->task(4, 'HS-REVIEW', 'Review smoke evidence and exposed assets', 'Review the affected zone, smoke evidence, and exposed assets remotely.'),
                    $this->task(5, 'HS-RECORD', 'Record actions and the training outcome', 'Record simulation observations only; do not claim physical inspection evidence.'),
                ],
            ],
            SafetyDrill::SCENARIO_FLAME_DETECTED => [
                'scenario' => SafetyDrill::SCENARIO_FLAME_DETECTED,
                'label' => 'Flame Detected',
                'tasks' => [
                    $this->task(1, 'FD-ACK', 'Acknowledge the simulated alert', 'Acknowledge from the system; remain at a safe location.'),
                    $this->task(2, 'FD-COMMS', 'Confirm training emergency communication', 'Use approved communication channels and confirm reported evacuation status.'),
                    $this->task(3, 'FD-OUTSIDE', 'Confirm personnel remain outside the risk area', 'Verify personnel status from a safe location without entering the affected area.'),
                    $this->task(4, 'FD-REVIEW', 'Review zone, assets, and exit guidance', 'Review the affected zone, exposed assets, and available exit guidance remotely.'),
                    $this->task(5, 'FD-HANDOVER', 'Record handover and the training outcome', 'Record simulation handover evidence without claiming physical response evidence.'),
                ],
            ],
            SafetyDrill::SCENARIO_SENSOR_OFFLINE => [
                'scenario' => SafetyDrill::SCENARIO_SENSOR_OFFLINE,
                'label' => 'Sensor Offline',
                'tasks' => [
                    $this->task(1, 'SO-ACK', 'Acknowledge the simulated offline alert', 'Acknowledge from the system; this simulation does not change physical sensor health.'),
                    $this->task(2, 'SO-MONITOR', 'Confirm safe redundant monitoring', 'Confirm a remote or manual watch only when it can be performed from a safe location.'),
                    $this->task(3, 'SO-REVIEW', 'Review the latest sensor evidence', 'Review the last heartbeat, last valid reading, and maintenance history remotely.'),
                    $this->task(4, 'SO-TICKET', 'Create or associate a maintenance ticket', 'Record the simulated service need without changing physical device state.'),
                    $this->task(5, 'SO-OUTCOME', 'Record monitoring status and the training outcome', 'State whether monitoring was restored or escalated in this simulation.'),
                ],
            ],
        ];
    }

    /** @return array{sequence: int, code: string, title: string, safety_note: string, required: bool} */
    private function task(int $sequence, string $code, string $title, string $safetyNote): array
    {
        return [
            'sequence' => $sequence,
            'code' => $code,
            'title' => $title,
            'safety_note' => $safetyNote,
            'required' => true,
        ];
    }
}
