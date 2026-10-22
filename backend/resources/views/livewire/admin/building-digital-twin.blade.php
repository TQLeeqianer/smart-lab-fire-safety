<div class="building-twin-page">
    <header class="building-twin-header">
        <div><x-admin.breadcrumb :items="[['Places', route('admin.places')], [$building->name, null]]" /><h1>{{ $building->name }}</h1><p>{{ $building->code }} &bull; {{ $building->address_or_block ?: 'Address not set' }} &bull; Click a room on the plan to see what is in it.</p>@if($canManage)<a class="building-twin-import" wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}"><i data-lucide="upload"></i> Import Floor Plan</a>@endif</div>
        <div class="building-twin-modes" role="tablist" aria-label="Building twin mode">@foreach(['live' => 'Live', 'assets' => 'Assets', 'risk' => 'Risk'] as $key => $label)<button type="button" wire:click="setMode('{{ $key }}')" class="{{ $mode === $key ? 'is-active' : '' }}" aria-selected="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
    </header>

    @if($setup['next'])
        <x-admin.next-step tone="warning" :title="'Setup '.$setup['done'].' of '.$setup['total'].': '.$setup['next']['title']" :action-url="$setup['next']['url']" :action-label="$setup['next']['label']">{{ $setup['next']['detail'] }}</x-admin.next-step>
    @endif

    <div class="building-twin-shell">
        <aside class="building-twin-nav">
            <label class="building-twin-area-picker">Floor Plan<select wire:model.live="selectedFloorPlanId" wire:change="selectFloorPlan($event.target.value)">@foreach($floorPlans as $floorPlan)<option value="{{ $floorPlan->id }}">{{ $floorPlan->floor_label ?: $floorPlan->name }}</option>@endforeach</select></label>
            <h2>Rooms</h2>
            @forelse($rooms as $room)<button type="button" wire:click="selectRoom({{ $room->id }})" class="{{ $selectedRoomId === $room->id ? 'is-selected' : '' }} {{ $criticalRoomIds->contains($room->id) ? 'is-critical' : '' }}"><span><b>{{ $room->room_code ?: $room->code }}</b>{{ $room->name }}</span><small>{{ $room->assets_count }} assets &bull; {{ $room->sensor_nodes_count }} sensors</small></button>@empty<p>No rooms in this building.</p>@endforelse
            @if($unmappedRooms->isNotEmpty())<section><h3>Not mapped</h3>@foreach($unmappedRooms as $room)<button type="button" wire:click="selectRoom({{ $room->id }})"><span><b>{{ $room->room_code ?: $room->code }}</b>{{ $room->name }}</span><small>Awaiting floor-plan zone</small></button>@endforeach</section>@endif
        </aside>

        <main class="building-twin-stage {{ $mode === 'risk' ? 'is-risk-mode' : '' }}">
            @if(!$plan)<div class="building-twin-empty"><i data-lucide="map"></i><h2>No building floor plan</h2><p>Upload a floor plan from Operations Management.</p></div>@else
                <div class="building-twin-grid"></div>
                <div class="twin-plan-frame" style="--plan-aspect: {{ $plan->imageAspectRatio() ?? 1.6 }}">
                @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} room map">
                    @foreach($displayZones as $zone)
                        @php($room = $rooms->firstWhere('id', $zone->area_id))
                        <polygon @if($room) wire:click="selectRoom({{ $room->id }})" @endif tabindex="0" class="building-room-zone {{ $selectedRoomId === $zone->area_id ? 'is-selected' : '' }} {{ $criticalRoomIds->contains($zone->area_id) ? 'is-critical' : '' }}" points="{{ collect($zone->polygon)->map(fn($p) => ($p[0] * 100).','.($p[1] * 100))->implode(' ') }}" aria-label="{{ $room?->name ?? $zone->name }}" />
                        <text x="{{ collect($zone->polygon)->avg(fn($p) => $p[0]) * 100 }}" y="{{ collect($zone->polygon)->avg(fn($p) => $p[1]) * 100 }}">{{ $room?->room_code ?? $zone->name }}</text>
                    @endforeach
                </svg>
                @foreach($nodes->whereNotNull('map_x')->whereNotNull('map_y') as $node)
                    <span data-sensor-marker="{{ $node->id }}" @if($selectedAsset?->node_id === $node->id) data-linked-sensor-marker="{{ $node->id }}" @endif class="building-twin-marker building-twin-marker--sensor {{ $selectedAsset?->node_id === $node->id ? 'is-linked' : '' }}" style="left:{{ $node->map_x * 100 }}%;top:{{ $node->map_y * 100 }}%" title="Sensor {{ $node->node_code }}" aria-label="Sensor {{ $node->node_code }}"><i data-lucide="radio-tower"></i></span>
                @endforeach
                @foreach($assets->whereNotNull('map_x')->whereNotNull('map_y') as $asset)
                    <button type="button" data-asset-marker="{{ $asset->id }}" @if($selectedAssetId === $asset->id) data-selected-asset-marker="{{ $asset->id }}" @endif wire:click="selectAsset({{ $asset->id }})" class="building-twin-marker building-twin-marker--asset {{ $selectedAssetId === $asset->id ? 'is-selected' : '' }}" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" title="{{ $asset->asset_name }}" aria-label="Select {{ $asset->asset_name }}"><i data-lucide="package"></i></button>
                @endforeach
                </div>
            @endif
        </main>

        <aside class="building-twin-details">
            @if(!$selectedRoom)<span class="twin-eyebrow">BUILDING OVERVIEW</span><h2>Select a room</h2><p>Inspect its assets, sensor coverage and active incidents.</p><dl><dt>Rooms</dt><dd>{{ $rooms->count() }}</dd><dt>Mapped</dt><dd>{{ $mappedRoomIds->count() }}</dd><dt>Not mapped</dt><dd>{{ $unmappedRooms->count() }}</dd></dl>
            @else
                <span class="twin-eyebrow">{{ $selectedRoom->room_code ?: $selectedRoom->code }}</span><h2>{{ $selectedRoom->name }}</h2><p>{{ $selectedRoom->area_type }} &bull; {{ $selectedRoom->floor ?: 'Floor not set' }}</p>
                @if($threeDReadyRoomIds->contains($selectedRoom->id))
                    <div class="building-twin-3d-state is-ready"><span>3D Ready</span><a wire:navigate href="{{ route('admin.buildings.rooms.twin-3d', [$building, $selectedRoom]) }}">Open room <i data-lucide="arrow-right"></i></a></div>
                @else
                    <div class="building-twin-3d-state"><span>Needs 3D setup</span>@if($canManage)<a wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}">Import Floor Plan</a>@endif</div>
                @endif
                <dl><dt>Asset value</dt><dd>RM {{ number_format($assets->sum('estimated_value'), 2) }}</dd><dt>Linked sensors</dt><dd>{{ $nodes->count() }}</dd><dt>Active alerts</dt><dd class="{{ $alerts->isNotEmpty() ? 'is-critical' : '' }}">{{ $alerts->count() }}</dd></dl>
                @if($categories->isNotEmpty())<section><h3>Asset categories</h3>@foreach($categories as $name => $count)<div><span>{{ $name }}</span><b>{{ $count }}</b></div>@endforeach</section>@endif
                <section><h3>Assets</h3>@forelse($assets as $asset)<button type="button" wire:click="selectAsset({{ $asset->id }})" class="{{ $selectedAssetId === $asset->id ? 'is-selected' : '' }}"><span><b>{{ $asset->asset_name }}</b><small>{{ $asset->assetType?->name ?? $asset->asset_type }}</small></span><strong>RM {{ number_format($asset->estimated_value, 2) }}</strong></button>@empty<p>No assets assigned.</p>@endforelse</section>
                @if($selectedAsset)<section><h3>Selected asset</h3><p><b>{{ $selectedAsset->asset_name }}</b><br>{{ $selectedAsset->sensorNode?->node_code ?? 'No linked sensor' }} &bull; {{ $selectedAsset->asset_status }}</p></section>@endif
            @endif
        </aside>
    </div>
</div>
