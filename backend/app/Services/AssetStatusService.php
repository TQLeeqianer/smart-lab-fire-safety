<?php

namespace App\Services;

use App\Models\Asset;

class AssetStatusService
{
    public function displayStatus(Asset $asset): string
    {
        if (in_array($asset->asset_status, ['Maintenance', 'Inactive'], true)) {
            return $asset->asset_status;
        }

        $alerts = $asset->sensorNode?->relationLoaded('alerts')
            ? $asset->sensorNode->alerts
            : $asset->sensorNode?->alerts()
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->get(['severity_level']);

        if ($alerts?->contains(fn ($alert): bool => $alert->severity_level === 'Critical')) {
            return 'Critical';
        }

        return $alerts?->isNotEmpty() ? 'At Risk' : 'Active';
    }

    public function atRiskCount(?int $nodeId = null): int
    {
        return Asset::query()
            ->whereNotIn('asset_status', ['Maintenance', 'Inactive'])
            ->when($nodeId, fn ($query) => $query->where('node_id', $nodeId))
            ->whereHas('sensorNode.alerts', fn ($query) => $query->whereIn('alert_status', ['New', 'Acknowledged']))
            ->count();
    }
}
