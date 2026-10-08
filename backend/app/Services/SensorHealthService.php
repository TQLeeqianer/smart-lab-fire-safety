<?php

namespace App\Services;

use App\Models\SensorNode;

class SensorHealthService
{
    public function status(SensorNode $node): string
    {
        if ($node->node_status === 'Inactive') {
            return 'Inactive';
        }

        $contacts = collect([
            $node->last_heartbeat_at,
            $node->last_seen_at,
            $node->latestReading?->recorded_at,
        ])->filter();
        $lastContact = $contacts->sortDesc()->first();
        if (! $lastContact) {
            return 'No Data';
        }

        return $lastContact->gte(now()->subSeconds(app(SensorPolicyService::class)->cadence()['offline_after_seconds']))
            ? 'Online'
            : 'Offline';
    }
}
