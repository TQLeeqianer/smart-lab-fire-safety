<div class="building-twin-page">
    <header class="building-twin-header">
        <div><x-admin.breadcrumb :items="[['Places', route('admin.places')], [$building->name, null]]" /><h1>{{ $building->name }}</h1><p>{{ $building->code }} &bull; {{ $building->address_or_block ?: 'Address not set' }}</p>@if($canManage)<div class="building-twin-manage"><a class="building-twin-import" wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}"><i data-lucide="upload"></i> {{ $floorPlans->isEmpty() ? 'Upload floor plan' : 'Floor plans' }}</a><a class="building-twin-import" href="#rooms"><i data-lucide="door-open"></i> Rooms ({{ $rooms->count() }})</a><button type="button" class="building-twin-import" wire:click="startEditingBuilding"><i data-lucide="pencil"></i> Edit building</button></div>@endif</div>
        <div class="building-twin-modes" role="tablist" aria-label="Building twin mode">@foreach(['live' => 'Live', 'assets' => 'Assets', 'risk' => 'Risk'] as $key => $label)<button type="button" wire:click="setMode('{{ $key }}')" class="{{ $mode === $key ? 'is-active' : '' }}" aria-selected="{{ $mode === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach</div>
    </header>

    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    @if($canManage && $editingBuilding)
        <section class="apple-data-card building-edit-card">
            <form wire:submit="saveBuilding" class="twin-management-form">
                <h3>Edit building</h3>
                <label>Building Name<input wire:model="buildingName">@error('buildingName')<small>{{ $message }}</small>@enderror</label>
                <label>Building Code<input wire:model="buildingCode">@error('buildingCode')<small>{{ $message }}</small>@enderror</label>
                <label>Address / Block<input wire:model="buildingAddress"></label>
                <label>Status<select wire:model="buildingStatus"><option>Active</option><option>Inactive</option></select></label>
                <div class="places-add-building__actions"><button type="button" class="apple-secondary-button" wire:click="stopEditingBuilding">Cancel</button><button class="apple-primary-button" type="submit">Save building</button></div>
            </form>
        </section>
    @endif


    @foreach($draftPlans as $draft)
        <section class="apple-next-step is-danger building-draft-plan" data-draft-plan="{{ $draft->id }}">
            <span class="apple-next-step__icon"><i data-lucide="eye-off" aria-hidden="true"></i></span>
            <div class="apple-next-step__text"><strong>The staff app cannot see {{ $draft->floor_label ?: $draft->name }} yet</strong><p>This floor plan is still a draft, so its rooms, sensors and alerts are not on the app map. Publish it once its rooms are marked.</p></div>
            <button type="button" class="apple-primary-button" wire:click="publishFloorPlan({{ $draft->id }})" wire:confirm="Publish this floor plan so staff can see its rooms in the app?">Publish to staff app</button>
        </section>
    @endforeach
    @error('publish')<p class="apple-form-error">{{ $message }}</p>@enderror

    @if($setup['next'])
        <section class="building-setup-strip" aria-label="Building setup">
            <div class="building-setup-strip__progress">
                <b>Setup {{ $setup['done'] }} of {{ $setup['total'] }}</b>
                @if($canManage)
                    <ol class="building-setup-steps">
                        @foreach($setup['steps'] as $key => $step)
                            <li @class(['is-done' => $step['done'], 'is-current' => ($setup['next']['step'] ?? null) === $key])>@if($step['url'] ?? null)<a href="{{ $step['url'] }}" @if(! str_contains($step['url'], '#')) wire:navigate @endif title="{{ $step['detail'] }}" aria-label="{{ $step['label'] }}: {{ $step['detail'] }}">@else<span title="{{ $step['detail'] }}">@endif<i data-lucide="{{ $step['done'] ? 'circle-check' : 'circle-dashed' }}" aria-hidden="true"></i>{{ $step['label'] }}@if($step['url'] ?? null)</a>@else</span>@endif</li>
                        @endforeach
                    </ol>
                @endif
            </div>
            <div class="building-setup-strip__next">
                <p><span>Next</span>{{ $justCreated ? 'Upload the floor plan' : $setup['next']['title'] }}</p>
                @if($setup['next']['url'])<a wire:navigate class="apple-primary-button" href="{{ $setup['next']['url'] }}">{{ $setup['next']['label'] }}</a>@endif
            </div>
        </section>
    @endif

    @if($setup['unwatched'])<p class="building-unwatched" role="note"><i data-lucide="radio-tower" aria-hidden="true"></i><span><b>No sensor in {{ implode(', ', $setup['unwatched']) }}.</b> SafeLab cannot detect a fire there.</span></p>@endif

    <div class="building-twin-shell">
        <aside class="building-twin-nav">
            @if($floorPlans->isNotEmpty())<label class="building-twin-area-picker">Floor Plan<select wire:model.live="selectedFloorPlanId" wire:change="selectFloorPlan($event.target.value)">@foreach($floorPlans as $floorPlan)<option value="{{ $floorPlan->id }}">{{ $floorPlan->floor_label ?: $floorPlan->name }}</option>@endforeach</select></label>@endif
            <h2>Rooms</h2>
            @forelse($rooms as $room)<button type="button" wire:click="selectRoom({{ $room->id }})" class="{{ $selectedRoomId === $room->id ? 'is-selected' : '' }} {{ $criticalRoomIds->contains($room->id) ? 'is-critical' : '' }}"><span><b>{{ $room->room_code ?: $room->code }}</b>{{ $room->name }}</span><small>@if($unmappedRooms->contains('id', $room->id))<em class="building-twin-unmapped">Not on the plan yet</em>@else{{ $room->assets_count }} {{ str('item')->plural($room->assets_count) }} &bull; {{ $room->sensor_nodes_count }} {{ str('sensor')->plural($room->sensor_nodes_count) }}@endif</small></button>@empty<p>No rooms in this building.</p>@endforelse
        </aside>

        <main id="building-map" class="building-twin-stage {{ $mode === 'risk' ? 'is-risk-mode' : '' }}">
            @if(!$plan)<div class="building-twin-empty"><i data-lucide="map"></i><h2>No building floor plan</h2><p>@if($canManage)<a wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}">Upload a floor plan</a> to see the rooms on a map.@else A manager has not published a floor plan yet.@endif</p></div>@else
                <div class="building-twin-grid"></div>
                @if($placingSensor || $placingAsset)<div class="building-twin-placing" role="status"><i data-lucide="crosshair"></i><span>Click where <b>{{ $placingSensor?->node_code ?? $placingAsset->asset_name }}</b> {{ $placingSensor ? 'is installed' : 'stands' }} in {{ $selectedRoom?->name }}.</span><button type="button" wire:click="cancelPlacingSensor">Cancel</button></div>@endif
                @error('placement')<p class="apple-form-error building-twin-placing-error">{{ $message }}</p>@enderror
                <div class="twin-plan-frame {{ $placingSensor || $placingAsset ? 'is-placing' : '' }}" style="--plan-aspect: {{ $plan->imageAspectRatio() ?? 1.6 }}" @if($placingSensor || $placingAsset) data-placing-sensor x-on:click="const r = $el.getBoundingClientRect(); $wire.placeSensorAt((event.clientX - r.left) / r.width, (event.clientY - r.top) / r.height)" @endif>
                @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} room map">
                    @foreach($displayZones as $zone)
                        @php($room = $rooms->firstWhere('id', $zone->area_id))
                        <polygon @if($room) wire:click="selectRoom({{ $room->id }})" wire:keydown.enter="selectRoom({{ $room->id }})" role="button" aria-label="{{ $room->name }}" @endif tabindex="0" class="building-room-zone {{ $selectedRoomId === $zone->area_id ? 'is-selected' : '' }} {{ $mode === 'live' && $criticalRoomIds->contains($zone->area_id) ? 'is-critical' : '' }} {{ $mode === 'risk' && $roomRisk->has($zone->area_id) ? 'is-risk-'.$roomRisk[$zone->area_id]['level'] : '' }} {{ $mode === 'assets' ? (($room?->assets_count ?? 0) > 0 ? 'has-equipment' : 'no-equipment') : '' }}" points="{{ collect($zone->polygon)->map(fn($p) => ($p[0] * 100).','.($p[1] * 100))->implode(' ') }}" aria-label="{{ $room?->name ?? $zone->name }}" />
                        <text x="{{ collect($zone->polygon)->avg(fn($p) => $p[0]) * 100 }}" y="{{ collect($zone->polygon)->avg(fn($p) => $p[1]) * 100 }}">{{ $room?->room_code ?? $zone->name }}@if($room && $mode === 'assets') · {{ $room->assets_count }} {{ str('item')->plural($room->assets_count) }}@elseif($room && $mode === 'risk' && $roomRisk->has($room->id)) · {{ $roomRisk[$room->id]['score'].'/100' }}@endif</text>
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
            <p class="building-twin-mode-hint" role="status">
                @if($mode === 'live')<i class="building-twin-key is-red" aria-hidden="true"></i>Red room = open alert
                @elseif($mode === 'assets')Number = items in the room. Dim room = no items
                @else Risk score out of 100<span class="building-twin-risk-key"><i class="is-high"></i>High <i class="is-medium"></i>Medium <i class="is-low"></i>Low</span>
                @endif
            </p>
        </main>

        <aside class="building-twin-details">
            @if(!$selectedRoom)<div class="building-twin-pick"><i data-lucide="mouse-pointer-click" aria-hidden="true"></i><h2>Click a room</h2><p>See its sensors and equipment here.</p>@if($unmappedRooms->isNotEmpty())<small>{{ $unmappedRooms->count() }} {{ str('room')->plural($unmappedRooms->count()) }} not on the plan yet</small>@endif</div>
            @else
                <span class="twin-eyebrow">{{ $selectedRoom->room_code ?: $selectedRoom->code }}</span><h2>{{ $selectedRoom->name }}</h2><p>{{ $selectedRoom->area_type }} &bull; {{ $selectedRoom->floor ?: 'Floor not set' }}</p>
                @if($threeDReadyRoomIds->contains($selectedRoom->id))
                    <div class="building-twin-3d-state is-ready"><span>3D Ready</span><a wire:navigate href="{{ route('admin.buildings.rooms.twin-3d', [$building, $selectedRoom]) }}">Open room <i data-lucide="arrow-right"></i></a></div>
                @else
                    <div class="building-twin-3d-state"><span>Needs 3D setup</span>@if($canManage)<a wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}">Import Floor Plan</a>@endif</div>
                @endif
                <dl><dt>Asset value</dt><dd>RM {{ number_format($assets->sum('estimated_value'), 2) }}</dd><dt>Linked sensors</dt><dd>{{ $nodes->count() }}</dd><dt>Active alerts</dt><dd class="{{ $alerts->isNotEmpty() ? 'is-critical' : '' }}">{{ $alerts->count() }}</dd></dl>
                @if($canManage)
                    <section class="building-twin-sensors" data-room-sensors>
                        <h3>Sensors in this room</h3>
                        @if($newDeviceKey)
                            <div class="building-twin-device-key"><b>Device key for {{ $newDeviceKeyFor }}</b><code>{{ $newDeviceKey }}</code><small>Put this key in the ESP32 firmware now. It is shown only once.</small><button type="button" wire:click="dismissDeviceKey">I have copied it</button></div>
                        @endif
                        @error('removeSensor')<p class="building-twin-sensors__error" role="alert">{{ $message }}</p>@enderror
                        @forelse($nodes as $node)
                            <div class="building-twin-sensor-row" wire:key="room-sensor-{{ $node->id }}">
                                <span><b>{{ $node->node_code }}</b><small>{{ $node->map_x !== null ? 'Placed on the plan' : 'Not placed yet' }}</small></span>
                                <button type="button" wire:click="startPlacingSensor({{ $node->id }})" @class(['is-active' => $placingSensorId === $node->id])>{{ $node->map_x !== null ? 'Move' : 'Place on plan' }}</button>
                                <button type="button" class="is-danger" wire:click="removeSensor({{ $node->id }})" wire:confirm="Remove {{ $node->node_code }} from this room? Its readings and alerts are kept, and you can bring it back from Sensor nodes with Show removed." aria-label="Remove {{ $node->node_code }}"><i data-lucide="trash-2"></i></button>
                            </div>
                        @empty
                            <p class="building-twin-sensors__empty">No sensor yet. A room is only watched once it has a sensor placed on the plan.</p>
                        @endforelse
                        <details class="building-twin-add" @if($errors->has('newSensorCode')) open @endif><summary><i data-lucide="plus" aria-hidden="true"></i>Add sensor</summary>
                        <form wire:submit="addSensor" class="building-twin-sensor-form">
                            <label>Sensor code<input wire:model="newSensorCode" placeholder="NODE-002">@error('newSensorCode')<small>{{ $message }}</small>@enderror</label>
                            <label>Where in the room<input wire:model="newSensorLocation" placeholder="Above the fume hood"></label>
                            <button type="submit" class="apple-secondary-button"><i data-lucide="radio-tower"></i>Add sensor</button>
                        </form>
                        </details>
                    </section>
                @endif
                @if($canManage)
                    <section class="building-twin-sensors" data-room-equipment id="room-equipment">
                        <h3>Equipment in this room</h3>
                        @foreach($assets as $asset)
                            <div class="building-twin-sensor-row" wire:key="room-asset-{{ $asset->id }}">
                                <span><b>{{ $asset->asset_name }}</b><small>{{ $asset->map_x !== null ? 'On the plan' : 'Not placed yet' }}</small></span>
                                <button type="button" wire:click="startPlacingAsset({{ $asset->id }})" @class(['is-active' => $placingAssetId === $asset->id])>{{ $asset->map_x !== null ? 'Move' : 'Place on plan' }}</button>
                                <button type="button" class="is-danger" wire:click="removeAsset({{ $asset->id }})" wire:confirm="Remove {{ $asset->asset_name }} from this room? You can bring it back from Equipment with Show removed." aria-label="Remove {{ $asset->asset_name }}"><i data-lucide="trash-2"></i></button>
                            </div>
                        @endforeach
                        <details class="building-twin-add" wire:key="add-equipment-{{ $selectedRoom->id }}" wire:ignore.self @if($errors->hasAny(['newAssetName', 'newAssetTypeId', 'newKindName', 'newAssetValue']) || $assets->isEmpty()) open @endif><summary><i data-lucide="plus" aria-hidden="true"></i>Add equipment</summary>
                        <form wire:submit="addEquipment" class="building-twin-sensor-form">
                            <label>Name<input wire:model="newAssetName" placeholder="Acetone cabinet">@error('newAssetName')<small>{{ $message }}</small>@enderror</label>
                            <label>Kind<select wire:model.live="newAssetTypeId"><option value="">Choose a kind</option>@foreach($assetTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach<option value="new">+ New kind…</option></select>@error('newAssetTypeId')<small>{{ $message }}</small>@enderror</label>
                            @if($newAssetTypeId === 'new')
                                <label>New kind<input wire:model="newKindName" placeholder="Fridge, Centrifuge, Cat">@error('newKindName')<small>{{ $message }}</small>@enderror</label>
                                <label>Group<select wire:model="newKindCategory">@foreach(\App\Services\AssetPhotoRecognitionService::CATEGORIES as $category)<option>{{ $category }}</option>@endforeach</select></label>
                            @endif
                            <label>Value (RM)<input wire:model="newAssetValue" type="number" min="0" step="0.01">@error('newAssetValue')<small>{{ $message }}</small>@enderror</label>
                            <label>What's inside<input wire:model="newAssetContents" placeholder="Ethanol 4 L, Acetone 2 L">@error('newAssetContents')<small>{{ $message }}</small>@enderror</label>
                            <button type="submit" class="apple-secondary-button"><i data-lucide="package"></i>Add equipment</button>
                        </form>
                        </details>
                    </section>
                @endif
                @if(! $canManage)
                <section><h3>Equipment</h3>@forelse($assets as $asset)<button type="button" wire:click="selectAsset({{ $asset->id }})" class="{{ $selectedAssetId === $asset->id ? 'is-selected' : '' }}"><span><b>{{ $asset->asset_name }}</b><small>{{ $asset->assetType?->name ?? $asset->asset_type }}</small></span><strong>RM {{ number_format($asset->estimated_value, 2) }}</strong></button>@empty<p>No equipment yet.</p>@endforelse</section>
                @endif
                @if($selectedAsset)<section><h3>Selected asset</h3><p><b>{{ $selectedAsset->asset_name }}</b><br>{{ $selectedAsset->sensorNode?->node_code ?? 'No linked sensor' }} &bull; {{ $selectedAsset->asset_status }}</p></section>@endif
            @endif
        </aside>
    </div>
    @if($canManage)
        <section class="apple-data-card building-assembly-card" id="assembly">
            <form wire:submit="saveAssemblyPoint" class="building-assembly">
                <div><h2>Assembly point</h2><p>Where people gather in a fire. Roll call starts here.</p></div>
                <label>Name<input wire:model="assemblyPointName" placeholder="Car park A, next to the guardhouse">@error('assemblyPointName')<small>{{ $message }}</small>@enderror</label>
                <label>Place on the map<input wire:model="assemblyPointLocation" placeholder="1.533161, 103.679852" inputmode="decimal"><span class="building-assembly__hint">In Google Maps, press and hold the spot and copy the numbers. "I am safe" is accepted within 60 m of it.@if($assemblyPointLocation !== '' && ! $errors->has('assemblyPointLocation')) <a href="https://maps.google.com/?q={{ urlencode($assemblyPointLocation) }}" target="_blank" rel="noopener">Check on the map</a>@endif</span>@error('assemblyPointLocation')<small>{{ $message }}</small>@enderror
                    <button type="button" class="apple-filter-button building-assembly__here" x-data x-on:click="navigator.geolocation ? navigator.geolocation.getCurrentPosition(p => $wire.set('assemblyPointLocation', p.coords.latitude.toFixed(6) + ', ' + p.coords.longitude.toFixed(6)), () => alert('This browser could not get your location. Paste it from Google Maps instead.'), { enableHighAccuracy: true, timeout: 15000 }) : alert('This browser cannot share its location.')"><i data-lucide="locate-fixed"></i>Use where I am now</button></label>
                <div class="building-assembly__backup-head"><h3>Backup point <span>(optional)</span></h3><p>If the main one is closed or unsafe on the day, Roll call can send everyone here with one button.</p></div>
                <label>Backup name<input wire:model="backupPointName" placeholder="Field behind Block C">@error('backupPointName')<small>{{ $message }}</small>@enderror</label>
                <label>Backup place on the map<input wire:model="backupPointLocation" placeholder="1.534200, 103.681000" inputmode="decimal">@if($backupPointLocation !== '' && ! $errors->has('backupPointLocation'))<span class="building-assembly__hint"><a href="https://maps.google.com/?q={{ urlencode($backupPointLocation) }}" target="_blank" rel="noopener">Check on the map</a></span>@endif @error('backupPointLocation')<small>{{ $message }}</small>@enderror</label>
                <button type="submit" class="apple-primary-button">{{ $setup['assemblyPoint'] ? 'Save' : 'Set assembly point' }}</button>
            </form>
        </section>
        <section class="apple-data-card building-rooms-card" id="rooms">
            <header class="apple-inventory-heading"><div><h2>Rooms in {{ $building->name }}</h2><p>Add a room here, or mark it on the floor plan.</p></div></header>
            <div class="building-rooms-layout">
                <form wire:submit="saveArea" @class(["twin-management-form", "is-editing" => $areaId]) x-data x-on:room-edit-started.window="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); $nextTick(() => $el.querySelector('input')?.focus())">
                    <h3>{{ $areaId ? 'Edit room' : 'Add room' }}</h3>@if($areaId)<p class="twin-management-form__editing">Change the details, then press Save room.</p>@endif
                    <label>Room Code<input wire:model="areaRoomCode" placeholder="R01">@error('areaRoomCode')<small>{{ $message }}</small>@enderror</label>
                    <label>Room Name<input wire:model="areaName" placeholder="Chemical Preparation Room">@error('areaName')<small>{{ $message }}</small>@enderror</label>
                    <label>Room Type<select wire:model="areaType">@foreach(['Laboratory','Storage','Server Room','Workshop','Other'] as $option)<option>{{ $option }}</option>@endforeach</select></label>
                    <label>Floor<input wire:model="areaFloor" placeholder="Ground" list="building-floor-options"><datalist id="building-floor-options">@foreach($floorPlans->pluck('floor_label')->merge($rooms->pluck('floor'))->filter()->unique() as $label)<option value="{{ $label }}"></option>@endforeach</datalist>@error('areaFloor')<small>{{ $message }}</small>@enderror</label>
                    <label>Status<select wire:model="areaStatus">@foreach(['Active','Restricted','Inactive'] as $option)<option>{{ $option }}</option>@endforeach</select></label>
                    <div class="places-add-building__actions">@if($areaId)<button type="button" class="apple-secondary-button" wire:click="cancelAreaEdit">Cancel</button>@endif<button class="apple-primary-button" type="submit"><i data-lucide="door-open"></i>{{ $areaId ? 'Save room' : 'Add room' }}</button></div>
                </form>
                <div class="apple-table-scroll">
                    <table class="apple-data-table">
                        <thead><tr><th>Room</th><th>Type</th><th>Floor</th><th>In staff app</th><th>Sensors</th><th>Equipment</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody>
                            @forelse($rooms as $room)
                                <tr wire:key="building-room-{{ $room->id }}" @class(["is-editing" => $areaId === $room->id]) @if($areaId === $room->id) aria-current="true" @endif>
                                    <td data-label="Room"><b>{{ $room->room_code ?: 'Not set' }}</b> {{ $room->name }}</td>
                                    <td data-label="Type">{{ $room->area_type }}</td>
                                    <td data-label="Floor">{{ $room->floor ?: 'Not set' }}</td>
                                    <td data-label="In staff app">@if($appRoomIds->contains($room->id))<span class="hierarchy-status hierarchy-status--active">Yes</span>@elseif($setupMappedRoomIds->contains($room->id))<span class="hierarchy-status hierarchy-status--restricted">Not yet</span><small class="building-rooms-why">Floor plan is a draft. Publish it above.</small>@else<span class="hierarchy-status hierarchy-status--inactive">No</span><small class="building-rooms-why">Not on the floor plan. <a class="building-rooms-mark" wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}">Mark it on the plan</a></small>@endif</td>
                                    <td data-label="Sensors">{{ $room->sensor_nodes_count }}</td>
                                    <td data-label="Equipment"><button type="button" class="building-rooms-equipment" wire:click="selectRoom({{ $room->id }})" x-on:click="$nextTick(() => setTimeout(() => document.getElementById('building-map')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 250))" aria-label="Equipment in {{ $room->name }}"><b>{{ $room->assets_count }}</b> {{ $room->assets_count === 1 ? 'item' : 'items' }}<span>Add / edit</span></button></td>
                                    <td data-label="Status"><span class="hierarchy-status hierarchy-status--{{ strtolower($room->status) }}">{{ $room->status }}</span></td>
                                    <td data-label="Actions"><div class="hierarchy-actions"><button type="button" wire:click="editArea({{ $room->id }})" title="Edit room" aria-label="Edit {{ $room->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deleteArea({{ $room->id }})" wire:confirm="Delete this empty room, or deactivate it if linked records exist?" title="Delete room" aria-label="Delete {{ $room->name }}"><i data-lucide="trash-2"></i></button></div></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="apple-empty-state">No rooms yet. Add one here, or create them from the floor plan outlines.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>
