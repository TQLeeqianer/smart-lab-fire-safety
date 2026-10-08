<div class="apple-collection-page">
    <header class="apple-page-header"><div><h1>Sensor Nodes</h1><p>Manage and monitor your deployed environmental sensors.</p></div><button class="apple-primary-button" wire:click="create"><i data-lucide="plus"></i>Add Sensor</button></header>
    <section class="apple-summary-grid apple-sensor-summary">
        <article><span><i data-lucide="radio-tower"></i></span><p>Total Active Nodes</p><strong>{{ $activeNodeCount }}</strong></article>
        <article><span class="is-danger"><i data-lucide="triangle-alert"></i></span><p>Nodes in Maintenance</p><strong>{{ $maintenanceNodeCount }}</strong></article>
        <article><span><i data-lucide="signal"></i></span><p>Network Availability</p><strong>{{ $monitoringNodeCount ? number_format(($onlineNodeCount / $monitoringNodeCount) * 100) : 0 }}%</strong></article>
    </section>
    <section class="apple-node-grid">
        @forelse($nodes as $node)
            @php($reading = $node->readings->first())
            <article wire:key="sensor-node-{{ $node->id }}" class="{{ $node->node_status === 'Warning' ? 'is-maintenance' : '' }}">
                <header><span class="apple-status-pill {{ $node->connectivity_status === 'Online' ? 'is-online' : ($node->connectivity_status === 'Offline' ? 'is-offline' : 'is-maintenance') }}">{{ $node->connectivity_status }} · {{ $node->node_status }}</span><button wire:click="edit({{ $node->id }})" aria-label="Edit {{ $node->node_code }}"><i data-lucide="ellipsis-vertical"></i></button></header>
                <h2>{{ $node->node_code }}</h2><small>{{ $node->location }}</small>
                <div class="apple-node-reading"><span><i data-lucide="thermometer"></i>Temp <b>{{ $reading ? $reading->temperature.' C' : '--' }}</b></span><span><i data-lucide="cloud"></i>Smoke <b>{{ $reading ? $reading->smoke_level : '--' }}</b></span></div>
                <footer><span><i data-lucide="signal"></i>{{ $node->last_seen_at ? 'Last seen '.$node->last_seen_at->diffForHumans() : 'No reading' }}</span><div><button wire:click="edit({{ $node->id }})">Details</button><button wire:click="rotateDeviceKey({{ $node->id }})" wire:confirm="Rotate this device key? The old key will stop working.">Rotate key</button>@if($node->node_status !== 'Inactive')<button class="apple-delete-button" wire:click="deactivate({{ $node->id }})" wire:confirm="Deactivate this sensor node?">Deactivate</button>@endif</div></footer>
            </article>
        @empty <p class="apple-empty-state">No Sensor Nodes found.</p>@endforelse
    </section>
    @if($generatedDeviceKey)<section class="apple-panel"><strong>Device key generated</strong><p>Copy this key into the matching ESP32 configuration now. It will not be shown again.</p><code>{{ $generatedDeviceKey }}</code></section>@endif
    @if($showForm)<div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer"><header><div><h2>{{ $editingId ? 'Edit Sensor Node' : 'Add Sensor Node' }}</h2><p>Configure node identity, area, and operational status.</p></div><button wire:click="$set('showForm', false)"><i data-lucide="x"></i></button></header><form wire:submit="save"><label>Node Code<input wire:model="nodeCode">@error('nodeCode')<small>{{ $message }}</small>@enderror</label><label>Lab / Area<select wire:model="areaId"><option value="">Select area</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->name }} &middot; {{ $area->code }}</option>@endforeach</select>@error('areaId')<small>{{ $message }}</small>@enderror</label><label>Node Status<select wire:model="nodeStatus"><option>Active</option><option>Warning</option><option>Inactive</option></select>@error('nodeStatus')<small>{{ $message }}</small>@enderror</label><label class="stitch-flame-toggle"><input wire:model="useGlobalThresholds" type="checkbox">Use global sensor policy</label><p class="apple-form-note">Thresholds are managed in System Settings. Disable the global policy only for an existing approved node override.</p><div><button type="button" wire:click="$set('showForm', false)">Cancel</button><button type="submit" class="stitch-primary-action">Save Sensor Node</button></div></form></aside></div>@endif
</div>
