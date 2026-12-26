<div class="room-3d" data-room-three-d-root data-room-three-d-placing="{{ $placing ? 'true' : 'false' }}" data-room-three-d-exit-url="{{ $canEditLayout ? route('admin.buildings.floor-plans.import', $building) : '' }}" data-room-three-d-sensor-url="{{ $canManageSensors ? route('admin.sensor-nodes') : '' }}">
    <script type="application/json" data-room-three-d-scene wire:ignore>@json($scene, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
    <header class="room-3d__header">
        <div><x-admin.breadcrumb :items="[['Places', route('admin.places')], [$building->name, route('admin.buildings.twin', $building)], [$room->name, null]]" /><p>Interactive 3D Room</p><h1>{{ $room->name }} @if($openAlerts->isNotEmpty())<span class="room-hub__status is-danger">{{ $openAlerts->first()->alert_type }}</span>@else<span class="room-hub__status is-success">All clear</span>@endif</h1><span>{{ $room->room_code ?: $room->code }} &middot; {{ $room->floor ?: 'Floor not set' }} &middot; {{ $room->area_type }}</span><x-admin.room-views :room="$room" active="3d" /></div>
        <div class="room-3d__actions">@if($plan->status !== 'Published')<span>Draft preview</span>@endif @if($canManageItems)<button type="button" class="apple-primary-button room-3d__add-button" wire:click="openAddItem"><i data-lucide="plus"></i>Add item</button>@endif @if($canManageSensors)<a wire:navigate href="{{ route('admin.buildings.twin', ['building' => $building, 'room' => $room->id]) }}"><i data-lucide="radio-tower"></i>Add sensor</a>@endif <button type="button" data-room-three-d-roof aria-pressed="false" wire:ignore><i data-lucide="panels-top-left"></i><span>Show roof</span></button><button type="button" data-room-three-d-reset wire:ignore><i data-lucide="rotate-ccw"></i><span>Reset view</span></button></div>
    </header>
    @if(session('room3dNotice'))<p class="room-3d__notice" role="status"><i data-lucide="circle-check"></i>{{ session('room3dNotice') }}</p>@endif
    @if($canManageItems && $unplacedAssets->isNotEmpty() && ! $adding)<button type="button" class="room-3d__unplaced-pill" wire:click="openAddItem"><i data-lucide="map-pin-off"></i>{{ $unplacedAssets->count() }} {{ Str::plural('item', $unplacedAssets->count()) }} in this room not placed yet</button>@endif
    <nav class="room-3d__modes" role="tablist" aria-label="3D room mode" wire:ignore><button type="button" role="tab" aria-selected="true" data-room-three-d-mode="live">Live</button><button type="button" role="tab" aria-selected="false" data-room-three-d-mode="assets">Assets</button><button type="button" role="tab" aria-selected="false" data-room-three-d-mode="risk">Risk</button><button type="button" role="tab" aria-selected="false" data-room-three-d-mode="coverage">Coverage</button></nav>
    <div class="room-3d__workspace">
        <section class="room-3d__stage" wire:ignore><canvas data-room-three-d-canvas></canvas><nav class="room-3d__views" data-room-three-d-views aria-label="Camera view"><button type="button" data-room-three-d-view="overview" aria-pressed="true"><i data-lucide="box"></i>Overview</button><button type="button" data-room-three-d-view="top" aria-pressed="false"><i data-lucide="map"></i>Top</button></nav><p class="room-3d__controls-hint">Drag to rotate &middot; Scroll to zoom &middot; Right-drag to pan</p><div class="room-3d__timeline" data-room-three-d-timeline data-help="fire-spread" hidden><button type="button" class="room-3d__play" data-room-three-d-play aria-label="Play the fire spread"><i data-lucide="play"></i><i data-lucide="pause"></i></button><span>Fire spread</span><nav role="tablist" aria-label="Fire spread over time"><button type="button" role="tab" aria-selected="true" data-room-three-d-time="0">Now</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="30">30 s</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="60">1 min</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="180">3 min</button></nav><output data-room-three-d-clock>0:00</output></div><div class="room-3d__loading" data-room-three-d-loading><span></span><strong>Building interactive room</strong><small>Linking walls, assets and live sensors</small></div><div data-room-three-d-fallback hidden><strong>3D unavailable</strong><p>This device cannot start the 3D renderer.</p><a wire:navigate href="{{ route('admin.buildings.twin', $building) }}">Room map</a></div><aside data-room-three-d-inspector>@if(count($scene['assets']) + count($scene['sensors']) === 0)<div data-room-three-d-empty><strong>No mapped items</strong><p>The room is ready. Add an Asset or Sensor position to display it here.</p></div>@else<strong>{{ count($scene['assets']) }} assets &middot; {{ count($scene['sensors']) }} sensors</strong><p>Select an item in the room to inspect its current state.</p>@endif</aside></section>
        @if($adding)
            <aside class="room-3d__add" aria-label="Add item to this room">
                @if($placing)
                    {{-- Move sits in the list far below the 3D room, so bring the room into view: that is where the next click goes. --}}
                    <div class="room-3d__placing" role="status" wire:key="placing-{{ $placingAssetId ?? 'new' }}" x-data x-init="$nextTick(() => $el.closest('.room-3d__workspace').scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }))"><i data-lucide="mouse-pointer-click"></i><strong>Click the floor where {{ $placingName ?: 'the item' }} goes</strong><p>Click or tap once in the 3D room. Dragging only turns the view.</p>@error('placement')<small class="room-3d__error">{{ $message }}</small>@enderror<button type="button" class="apple-secondary-button" wire:click="cancelPlacing">{{ $movingItem ? 'Cancel' : 'Back' }}</button></div>
                @else
                    <header><h2>Add item</h2><button type="button" wire:click="closeAddItem" aria-label="Close"><i data-lucide="x"></i></button></header>
                    <form wire:submit="choosePosition">
                        <label>Photo <span>optional, the system recognises the item</span><input type="file" wire:model="itemPhoto" accept="image/png,image/jpeg,image/webp" capture="environment">@error('itemPhoto')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                        <p class="room-3d__hint" wire:loading wire:target="itemPhoto">Recognising the photo&hellip;</p>@if($itemRecognition)<p class="room-3d__hint" wire:loading.remove wire:target="itemPhoto">{{ $itemRecognition }}</p>@endif
                        <label>Name<input wire:model="itemName" placeholder="Waste Bin A">@error('itemName')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                        <label>Value (RM)<input wire:model="itemValue" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0">@error('itemValue')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                        <label>Type<select wire:model.live="itemTypeChoice"><option value="">Choose a type</option>@foreach($assetTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach<option value="new">+ New type</option></select>@error('itemTypeChoice')<small class="room-3d__error">Choose a type, or upload a photo.</small>@enderror</label>
                        @if($itemTypeChoice === 'new')
                            <div class="room-3d__new-type">
                                <label>New type name<input wire:model="newTypeName" placeholder="Waste Bin">@error('newTypeName')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                                <div><label>Shape<select wire:model.live="newTypeShape">@foreach($assetShapes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label><label>Colour<input type="color" wire:model.live.debounce.250ms="newTypeColor"></label></div>
                                <div><label>Category<select wire:model="newTypeCategory"><option value="">From the shape</option>@foreach(\App\Services\AssetPhotoRecognitionService::CATEGORIES as $option)<option>{{ $option }}</option>@endforeach</select></label><label>Fire risk<select wire:model="newTypeRisk"><option value="">From the shape</option>@foreach(\App\Services\AssetPhotoRecognitionService::RISKS as $option)<option>{{ $option }}</option>@endforeach</select></label></div>
                            </div>
                        @endif
                        @error('placement')<small class="room-3d__error">{{ $message }}</small>@enderror
                        <button class="apple-primary-button" type="submit"><i data-lucide="map-pin"></i>Next: place it in the room</button>
                    </form>
                    @if($unplacedAssets->isNotEmpty())
                        <section class="room-3d__unplaced"><h3>Not placed yet</h3>@foreach($unplacedAssets as $asset)<div><span><strong>{{ $asset->asset_name }}</strong><small>{{ $asset->asset_type }}</small></span><button type="button" class="apple-secondary-button" wire:click="startPlacing({{ $asset->id }})">Place</button></div>@endforeach</section>
                    @endif
                @endif
            </aside>
        @endif
    </div>

    <section class="room-assistant" aria-label="Room assistant">
        <form class="room-assistant__bar" wire:submit="askAssistant">
            <span class="room-assistant__badge" aria-hidden="true"><i data-lucide="sparkles"></i></span>
            <input wire:model="command" data-room-assistant-input maxlength="300" autocomplete="off" placeholder="Tell the room what to add, move or find, e.g. add a fire extinguisher next to the main door" aria-label="Tell the room what to add, move or find">
            <select data-room-assistant-language aria-label="Language you speak in" wire:ignore><option value="zh-CN">中文</option><option value="en-MY">EN</option><option value="ms-MY">BM</option></select>
            <button type="button" class="room-assistant__mic" data-room-assistant-mic aria-pressed="false" title="Speak" wire:ignore><i data-lucide="mic"></i><span>Speak</span></button>
            <button type="submit" class="apple-primary-button" wire:loading.attr="disabled" wire:target="askAssistant"><span wire:loading.remove wire:target="askAssistant">Go</span><span wire:loading wire:target="askAssistant">Reading&hellip;</span></button>
        </form>
        @error('command')<small class="room-3d__error">{{ $message }}</small>@enderror
        @if($proposal)
            <div class="room-assistant__card" data-kind="{{ $proposal['kind'] }}" data-tone="{{ $proposal['tone'] ?? '' }}" role="status" wire:key="assistant-{{ md5(json_encode($proposal)) }}">
                @if(($proposal['text'] ?? '') !== '')<p class="room-assistant__heard">&ldquo;{{ $proposal['text'] }}&rdquo;</p>@endif
                <strong>{{ $proposal['summary'] }}</strong>
                @if(! empty($proposal['reason']))<p>{{ $proposal['reason'] }}</p>@endif
                @if($proposal['kind'] === 'add')
                    <div class="room-assistant__fields">
                        <label>Name<input wire:model="proposalName">@error('proposalName')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                        <label>Value (RM)<input wire:model="proposalValue" type="number" min="0" step="0.01" inputmode="decimal" placeholder="0">@error('proposalValue')<small class="room-3d__error">{{ $message }}</small>@enderror</label>
                    </div>
                @endif
                @error('proposal')<small class="room-3d__error">{{ $message }}</small>@enderror
                <div class="room-assistant__actions">
                    @if(in_array($proposal['kind'], ['add', 'move'], true))
                        <button type="button" class="apple-primary-button" wire:click="confirmAssistant" wire:loading.attr="disabled"><i data-lucide="check"></i>{{ $proposal['kind'] === 'add' ? (count($proposal['items']) > 1 ? 'Add '.count($proposal['items']).' items' : 'Add to room') : 'Move it' }}</button>
                        <button type="button" class="apple-secondary-button" wire:click="placeAssistantByHand">Pick the spot myself</button>
                        <button type="button" class="apple-secondary-button" wire:click="cancelAssistant">Cancel</button>
                    @else
                        <button type="button" class="apple-secondary-button" wire:click="cancelAssistant">OK</button>
                    @endif
                </div>
            </div>
        @else
            <div class="room-assistant__examples"><span>Try</span>@foreach(['在主门旁边加一个灭火器', 'Move the chemical drum to the back left corner', '出口在哪里', 'Tambah satu tong sampah di sudut'] as $example)<button type="button" data-room-assistant-example="{{ $example }}">{{ $example }}</button>@endforeach</div>
        @endif
    </section>

    <section class="room-hub" aria-label="About this room">
        <article class="room-hub__about">
            <h2>About this room</h2>
            <dl>
                <div><dt>Status</dt><dd class="{{ $openAlerts->isNotEmpty() ? 'is-danger' : 'is-success' }}">{{ $openAlerts->isNotEmpty() ? $openAlerts->count().' open '.Str::plural('alert', $openAlerts->count()) : 'All clear' }}</dd></div>
                <div><dt>Equipment</dt><dd>{{ $assets->count() }} {{ Str::plural('item', $assets->count()) }} &middot; RM {{ number_format((float) $assets->sum('estimated_value'), 0) }}</dd></div>
                <div><dt>Watched by</dt><dd>{{ $nodes->count() }} {{ Str::plural('sensor', $nodes->count()) }}@if($nodes->where('health_status', 'Offline')->isNotEmpty()) ({{ $nodes->where('health_status', 'Offline')->count() }} offline)@endif</dd></div>
                <div><dt>Room risk</dt><dd>{{ $roomRisk }}</dd></div>
                <div><dt>Last drill</dt><dd>{{ $lastDrill ? ($lastDrill->started_at?->format('j M Y') ?? $lastDrill->created_at->format('j M Y')).' · '.$lastDrill->status : 'None yet' }}</dd></div>
                <div><dt>Person in charge</dt><dd>{{ $room->personInCharge?->full_name ?: 'Not set' }}</dd></div>
            </dl>
            <h2 class="room-hub__fire-heading">If there is a fire here</h2>
            <x-admin.fire-advice :advice="$fireAdvice" data-help="room-fire-advice" />
            @if(auth()->user()?->hasPermission('alert.view'))<a class="room-hub__sign-link" href="{{ route('admin.roll-call.safety-signs', ['building' => $room->building_id, 'room' => $room->id]) }}" target="_blank" rel="noopener"><i data-lucide="printer"></i>Print the door safety sign</a>@endif
            @if($storageClashes !== [])
                <h2 class="room-hub__fire-heading">Chemicals to keep apart</h2>
                <x-admin.chemical-clashes :clashes="$storageClashes" class="is-card" />
            @endif
        </article>

        <article class="room-hub__details">
            <nav class="apple-section-tabs" aria-label="Room lists">
                @foreach(['equipment' => 'Equipment ('.$assets->count().')', 'sensors' => 'Sensors ('.$nodes->count().')', 'alerts' => 'Alert history'] as $key => $label)
                    <button type="button" wire:click="showDetails('{{ $key }}')" class="{{ $detailTab === $key ? 'is-active' : '' }}" aria-pressed="{{ $detailTab === $key ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </nav>

            @if($detailTab === 'equipment')
                <div class="room-hub__table"><table>
                    <thead><tr><th>Item</th><th>Kind</th><th>Value</th><th>Watched by</th><th>Status</th>@if($canManageItems)<th>Actions</th>@endif</tr></thead>
                    <tbody>
                        @forelse($assets as $asset)
                            <tr><td><b>{{ $asset->asset_name }}</b>@if($asset->map_x === null)<small>Not placed yet</small>@endif</td><td>{{ $asset->assetType?->name ?? $asset->asset_type }}</td><td>RM {{ number_format((float) $asset->estimated_value, 0) }}</td><td>{{ $asset->sensorNode?->node_code ?? 'No sensor' }}</td><td>@if($atRiskNodeIds->contains($asset->node_id))<span class="room-hub__pill is-danger">At risk</span>@else<span class="room-hub__pill is-success">Safe</span>@endif</td>@if($canManageItems)<td class="room-hub__actions"><button type="button" wire:click="startPlacing({{ $asset->id }})" aria-label="Move {{ $asset->asset_name }}" title="Move on the floor"><i data-lucide="crosshair"></i>{{ $asset->map_x === null ? 'Place' : 'Move' }}</button><button type="button" class="is-danger" wire:click="removeItem({{ $asset->id }})" wire:confirm="Remove {{ $asset->asset_name }} from {{ $room->name }}? You can bring it back from Equipment with Show removed." aria-label="Remove {{ $asset->asset_name }}" title="Remove from room"><i data-lucide="trash-2"></i>Remove</button></td>@endif</tr>
                        @empty
                            <tr><td colspan="{{ $canManageItems ? 6 : 5 }}" class="room-hub__empty">No equipment yet.@if($canManageItems) <button type="button" wire:click="openAddItem">Add the first item</button>@endif</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @elseif($detailTab === 'sensors')
                <div class="room-hub__table"><table>
                    <thead><tr><th>Sensor</th><th>State</th><th>Latest reading</th><th>Watches</th></tr></thead>
                    <tbody>
                        @forelse($nodes as $node)
                            @php($reading = $node->latestReading)
                            <tr><td><b>{{ $node->node_code }}</b>@if($node->map_x === null)<small>Not placed on the plan</small>@endif</td><td>@if($atRiskNodeIds->contains($node->id))<span class="room-hub__pill is-danger">In alarm</span>@elseif($node->health_status === 'Offline')<span class="room-hub__pill">Offline</span>@else<span class="room-hub__pill is-success">{{ $node->node_status }}</span>@endif</td><td>@if($reading){{ number_format((float) $reading->temperature, 1) }} °C &middot; smoke {{ $reading->smoke_level }}@if($reading->flame_detected) &middot; flame @endif<small>{{ $reading->recorded_at?->diffForHumans() }}</small>@else No reading yet @endif</td><td>{{ $assets->where('node_id', $node->id)->count() }} {{ Str::plural('item', $assets->where('node_id', $node->id)->count()) }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="room-hub__empty">No sensor in this room, so nothing is watching it.@if($canManageSensors) <a wire:navigate href="{{ route('admin.sensor-nodes') }}">Add a sensor</a>@endif</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @else
                <div class="room-hub__table"><table>
                    <thead><tr><th>Alert</th><th>When</th><th>Severity</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($recentAlerts as $alert)
                            <tr><td>@if($canViewAlerts)<a wire:navigate href="{{ route('admin.alerts', ['alert' => $alert->id]) }}"><b>{{ $alert->alert_type }}</b></a>@else<b>{{ $alert->alert_type }}</b>@endif<small>{{ $alert->sensorNode?->node_code }}@if($alert->source === 'simulation') &middot; simulation @endif</small></td><td>{{ $alert->triggered_at?->diffForHumans() }}</td><td>{{ $alert->severity_level }}</td><td><span class="room-hub__pill {{ in_array($alert->alert_status, ['New', 'Acknowledged'], true) ? 'is-danger' : 'is-success' }}">{{ $alert->alert_status }}</span></td></tr>
                        @empty
                            <tr><td colspan="4" class="room-hub__empty">No alerts recorded for this room.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            @endif
        </article>
    </section>
</div>
