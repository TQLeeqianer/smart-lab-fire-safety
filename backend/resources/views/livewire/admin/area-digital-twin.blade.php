<div class="{{ $presentationMode ? 'cc-livewire-root' : 'digital-twin-page' }}" @if(! $presentationMode) data-twin-root @endif>
@if($presentationMode)
    @if($replay)
        @include('livewire.admin.partials.incident-replay-theatre')
    @else
        @include('livewire.admin.partials.incident-command-centre')
    @endif
@else
    <header class="digital-twin-header">
        <div><a wire:navigate href="{{ $canManage ? route('admin.operations') : route(auth()->user()->adminHomeRoute()) }}">{{ $canManage ? 'Buildings & Rooms' : (auth()->user()->hasPermission('dashboard.view') ? 'Dashboard' : 'Home') }}</a><h1>{{ $area->name }} Digital Twin</h1><p>{{ $area->code }} &bull; {{ $area->area_type }} &bull; {{ $area->buildingName() ?: 'Building not set' }}{{ $area->floor ? ' / '.$area->floor : '' }}</p></div>
        <div class="digital-twin-actions">@if($canManage)<a wire:navigate href="{{ route('admin.areas.twin.builder', $area) }}"><i data-lucide="waypoints"></i>Build Twin</a><button type="button" wire:click="toggleEditMode"><i data-lucide="scan-line"></i>{{ $editMode ? 'Finish Layout' : 'Edit Layout' }}</button>@endif<button type="button" data-reset-view aria-label="Reset view"><i data-lucide="focus"></i></button><button type="button" data-fullscreen aria-label="Fullscreen"><i data-lucide="maximize-2"></i></button></div>
    </header>

    <div class="digital-twin-toolbar">
        <label class="twin-area-selector"><span>Room</span><select onchange="window.location.href=this.value">@foreach($allAreas as $option)<option value="{{ route('admin.areas.twin', $option) }}" @selected($option->is($area))>{{ $option->name }}</option>@endforeach</select></label>
        <div class="digital-twin-modes" role="tablist" aria-label="Digital twin view">@foreach(['live' => 'Live', 'assets' => 'Assets', 'risk' => 'Risk'] as $key => $label)<button type="button" wire:click="setMode('{{ $key }}')" class="{{ $mode === $key ? 'is-active' : '' }}" aria-selected="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
        <span><i data-lucide="radio"></i>Last updated {{ now(config('app.operational_timezone'))->format('H:i:s') }}</span>
    </div>

    @if(!$plan)
        <section class="digital-twin-empty"><i data-lucide="map"></i><h2>No floor plan uploaded</h2><p>Upload this floor's plan in Buildings &amp; Rooms to start mapping this room.</p></section>
    @else
        <div class="digital-twin-layout">
            <section class="digital-twin-stage {{ $mode === 'risk' ? 'is-risk-mode' : '' }} {{ $editMode ? 'is-editing' : '' }}" data-twin-stage data-plan-id="{{ $plan->id }}">
                <div class="digital-twin-grid"></div>
                <div class="twin-plan-frame {{ $viewport ? 'is-cropped' : '' }}" data-plan-frame style="--plan-aspect: {{ ($plan->imageAspectRatio() ?? 1.6) * ($viewport ? $viewport['w'] / $viewport['h'] : 1) }}">
                <div class="twin-plan-canvas" data-plan-canvas @if($viewport) style="left: {{ -$viewport['x'] / $viewport['w'] * 100 }}%; top: {{ -$viewport['y'] / $viewport['h'] * 100 }}%; width: {{ 100 / $viewport['w'] }}%; height: {{ 100 / $viewport['h'] }}%; --plan-text-scale: {{ min($viewport['w'], $viewport['h']) }}" @endif>
                @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} zone map">
                    @foreach($plan->zones as $zone)
                        @php($critical = $alertZoneIds->contains($zone->id))
                        <polygon tabindex="0" aria-label="{{ $zone->name }} - {{ $critical ? 'active alert' : $zone->baseline_risk_level.' risk' }}" class="twin-zone {{ $critical ? 'is-critical' : '' }} is-{{ strtolower($zone->baseline_risk_level) }}" points="{{ collect($zone->polygon)->map(fn($p) => ($p[0] * 100).','.($p[1] * 100))->implode(' ') }}" />
                        <text x="{{ collect($zone->polygon)->avg(fn($p) => $p[0]) * 100 }}" y="{{ collect($zone->polygon)->avg(fn($p) => $p[1]) * 100 }}">{{ $zone->name }}</text>
                    @endforeach
                    <polyline data-zone-preview class="twin-zone-preview" points="" />
                </svg>
                @foreach($nodes->whereNotNull('map_x') as $node)
                    @php($nodeAlert = $alerts->firstWhere('node_id', $node->id))
                    <button type="button" wire:click="selectEntity('sensor', {{ $node->id }})" class="twin-marker twin-sensor {{ $nodeAlert ? 'is-alert' : '' }}" style="left:{{ $node->map_x * 100 }}%;top:{{ $node->map_y * 100 }}%" aria-label="Sensor {{ $node->node_code }}"><i data-lucide="radio-tower"></i><span>{{ $node->node_code }}</span></button>
                @endforeach
                @foreach($assets->whereNotNull('map_x') as $asset)
                    <button type="button" wire:click="selectEntity('asset', {{ $asset->id }})" class="twin-marker twin-asset {{ $mode === 'live' ? 'is-muted' : '' }}" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" aria-label="Asset {{ $asset->asset_name }}"><i data-lucide="package"></i><span>{{ $asset->asset_name }}</span></button>
                @endforeach
                </div>
                </div>
                @if($editMode)<div class="twin-editor-hint">Click points to draw a zone, or select an unpositioned item then click its location.</div>@endif
            </section>

            <aside class="digital-twin-drawer">
                @if($mode === 'live')
                    <section class="twin-mode-summary"><span class="twin-eyebrow">Sensor health</span><h2>{{ $nodes->where('health_status', 'Online')->count() }} online</h2><dl><dt>Offline</dt><dd>{{ $nodes->where('health_status', 'Offline')->count() }}</dd><dt>No data</dt><dd>{{ $nodes->where('health_status', 'No Data')->count() }}</dd></dl></section>
                @elseif($mode === 'assets')
                    <section class="twin-mode-summary"><span class="twin-eyebrow">Protected inventory</span><h2>{{ $assets->count() }} assets</h2><dl><dt>Estimated value</dt><dd>RM {{ number_format($assets->sum('estimated_value'), 2) }}</dd><dt>High/Critical risk</dt><dd>{{ $assets->filter(fn($item) => in_array($item->assetType?->default_risk_level, ['High', 'Critical'], true))->count() }}</dd></dl></section>
                @else
                    <section class="twin-mode-summary"><span class="twin-eyebrow">Zone risk profile</span><h2>{{ $plan->zones->whereIn('baseline_risk_level', ['High', 'Critical'])->count() }} elevated</h2><dl><dt>Critical zones</dt><dd>{{ $plan->zones->where('baseline_risk_level', 'Critical')->count() }}</dd><dt>Active incidents</dt><dd>{{ $alerts->count() }}</dd></dl></section>
                @endif
                @if($alerts->isNotEmpty())
                    <div class="twin-incident"><span>ACTIVE INCIDENT</span><h2>{{ $alert->alert_type }}</h2><p>{{ $alert->sensorNode?->node_code }} in {{ $alert->sensorNode?->floorPlanZone?->name ?? $area->name }}</p>@if($triggerDescription)<p class="twin-trigger-detail">{{ $triggerDescription }}</p>@endif<strong>Affected assets: {{ $affected->count() }}</strong><small>{{ $affectedSource }}</small>@foreach($affected as $item)<small>{{ $item->asset_name }} &bull; RM {{ number_format($item->estimated_value, 2) }}</small>@endforeach<a wire:navigate href="{{ route('admin.alerts') }}">View alert</a><a href="{{ route('admin.areas.twin', $area).'?presentation=1&replay='.$alert->id }}">Replay incident</a></div>
                @elseif($selected)
                    <span class="twin-eyebrow">{{ strtoupper($selectedKind) }}</span><h2>{{ $selectedKind === 'asset' ? $selected->asset_name : $selected->node_code }}</h2><p>{{ $selected->floorPlanZone?->name ?? 'Not assigned to a zone' }}</p>
                    @if($selectedKind === 'sensor')<dl><dt>Status</dt><dd>{{ $selected->health_status ?? $selected->node_status }}</dd><dt>Temperature</dt><dd>{{ $selected->latestReading?->temperature ?? 'No recent data' }}</dd><dt>Smoke</dt><dd>{{ $selected->latestReading?->smoke_level ?? 'No recent data' }}</dd></dl>@else<dl><dt>Type</dt><dd>{{ $selected->assetType?->name ?? $selected->asset_type }}</dd><dt>Status</dt><dd>{{ $selected->asset_status }}</dd><dt>Value</dt><dd>RM {{ number_format($selected->estimated_value, 2) }}</dd></dl>@endif
                @else
                    <span class="twin-eyebrow">AREA STATUS</span><h2>{{ $alerts->isEmpty() ? 'Monitoring normal' : 'Attention required' }}</h2><p>Select a zone, sensor, or asset to inspect its details.</p><dl><dt>Zones</dt><dd>{{ $plan->zones->count() }}</dd><dt>Sensors</dt><dd>{{ $nodes->count() }}</dd><dt>Assets</dt><dd>{{ $assets->count() }}</dd></dl>
                @endif

                @if($editMode)
                    <div class="twin-editor-panel"><h3>Layout editor</h3><label>New zone name<input data-zone-name value="New Zone"></label><div><button type="button" data-save-zone>Save drawn zone</button><button type="button" data-clear-zone>Clear</button></div>@error('zonePoints')<small class="twin-editor-error">{{ $message }}</small>@enderror @error('placement')<small class="twin-editor-error">{{ $message }}</small>@enderror @foreach($plan->zones as $zone)<div class="twin-zone-row"><input wire:model="zoneNames.{{ $zone->id }}" aria-label="Zone name"><select wire:model="zoneRisks.{{ $zone->id }}" aria-label="Zone risk">@foreach(['Low','Medium','High','Critical'] as $risk)<option>{{ $risk }}</option>@endforeach</select><button type="button" wire:click="saveZoneDetails({{ $zone->id }})" aria-label="Save {{ $zone->name }}"><i data-lucide="save"></i></button><button type="button" wire:click="deleteZone({{ $zone->id }})" wire:confirm="Delete this zone and unassign its markers?" aria-label="Delete {{ $zone->name }}"><i data-lucide="trash-2"></i></button></div>@endforeach<h3>Unpositioned</h3>@forelse($nodes->whereNull('map_x') as $node)<button type="button" data-place-kind="sensor" data-place-id="{{ $node->id }}">Sensor &bull; {{ $node->node_code }}</button>@empty @endforelse @forelse($assets->whereNull('map_x') as $asset)<button type="button" data-place-kind="asset" data-place-id="{{ $asset->id }}">Asset &bull; {{ $asset->asset_name }}</button>@empty @endforelse</div>
                @endif
            </aside>
        </div>
    @endif
@endif
</div>

@script
<script>
(() => {
    // Delegated from the component root so the editor controls keep working after Livewire re-renders them.
    const root = $wire.$el;
    let points = [];
    let placement = null;
    const draw = () => root.querySelector('[data-zone-preview]')?.setAttribute('points', points.map(p => `${p[0] * 100},${p[1] * 100}`).join(' '));
    root.addEventListener('click', event => {
        const placeButton = event.target.closest('[data-place-kind]');
        if (placeButton) {
            placement = {kind: placeButton.dataset.placeKind, id: Number(placeButton.dataset.placeId)};
            root.querySelectorAll('[data-place-kind]').forEach(button => button.classList.toggle('is-selected', button === placeButton));
            return;
        }
        if (event.target.closest('[data-save-zone]')) {
            $wire.saveZone(root.querySelector('[data-zone-name]')?.value || '', points);
            points = [];
            draw();
            return;
        }
        if (event.target.closest('[data-clear-zone]')) { points = []; draw(); return; }
        if (event.target.closest('[data-fullscreen]')) { root.requestFullscreen?.(); return; }
        if (event.target.closest('[data-reset-view]')) {
            points = [];
            placement = null;
            draw();
            if (document.fullscreenElement) document.exitFullscreen?.();
            $wire.selectEntity('', 0);
            return;
        }
        const frame = event.target.closest('[data-plan-frame]');
        if (!frame || !$wire.editMode || event.target.closest('.twin-marker')) return;
        // On a shared floor plan the frame shows only this room, so map clicks against the full plan inside it.
        const rect = (frame.querySelector('[data-plan-canvas]') ?? frame).getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const y = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        if (placement) { $wire.positionEntity(placement.kind, placement.id, x, y, null); placement = null; return; }
        points.push([x, y]);
        draw();
    });
})();
</script>
@endscript
