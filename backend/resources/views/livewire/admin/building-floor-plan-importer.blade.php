<div class="floor-importer" data-floor-plan-importer>
    <script type="application/json" data-floor-proposals>@json($proposals)</script>
    <script type="application/json" data-floor-features>@json($features)</script>
    <header class="floor-importer__header">
        <div>
            <a wire:navigate href="{{ route('admin.buildings.twin', $building) }}" class="floor-importer__back">&larr; Back to building twin</a>
            <p class="floor-importer__eyebrow">3D TWIN STUDIO</p>
            <h1>Import Floor Plan</h1>
            <p>Convert one approved building plan into verified room boundaries before generating the 3D twin.</p>
        </div>
        <div class="floor-importer__steps" aria-label="Import progress">
            <span class="is-active">1 Upload</span><span class="{{ $stage !== 'upload' ? 'is-active' : '' }}">2 Review</span><span class="{{ $stage === 'complete' ? 'is-active' : '' }}">3 Build</span>
        </div>
    </header>

    @if($plan)
        <div class="floor-importer__plan-bar">
            <label>Floor plan
                <select wire:change="switchPlan($event.target.value)" aria-label="Floor plan">
                    @foreach($plans as $option)<option value="{{ $option->id }}" @selected($option->id === $plan->id)>{{ $option->floor_label ?: 'No floor' }} &middot; {{ $option->name }} ({{ $option->status }})</option>@endforeach
                </select>
            </label>
            @if($stage !== 'upload')<button type="button" class="floor-importer__secondary" wire:click="startUpload"><i data-lucide="upload"></i> New floor or replace image</button>@endif
        </div>
    @endif

    @if($successMessage)<div class="floor-importer__success">{{ $successMessage }}</div>@endif

    @if($stage === 'upload')
        <section class="floor-importer__upload">
            <div class="floor-importer__upload-mark"><i data-lucide="scan-line"></i></div>
            <div><h2>Upload the building floor plan</h2><p>PNG, JPG or WebP, up to 10 MB. Clear dark walls on a light background give the best result.@if($plans->isNotEmpty()) Using an existing floor name replaces that floor's image and keeps its outlines for review; a new floor name adds another floor.@endif</p></div>
            <div class="floor-importer__fields">
                <label>Plan name<input wire:model="planName" type="text"></label>
                <label>Floor<input wire:model="floorLabel" type="text"></label>
                <label class="floor-importer__file">Plan image<input wire:model="planImage" type="file" accept="image/png,image/jpeg,image/webp"></label>
            </div>
            @error('planName')<p class="floor-importer__error">{{ $message }}</p>@enderror
            @error('floorLabel')<p class="floor-importer__error">{{ $message }}</p>@enderror
            @error('planImage')<p class="floor-importer__error">{{ $message }}</p>@enderror
            <div class="floor-importer__complete-actions">
                @if($plan)<button class="floor-importer__secondary" type="button" wire:click="cancelUpload">Cancel</button>@endif
                <button class="floor-importer__primary" type="button" wire:click="saveUpload" wire:loading.attr="disabled">Analyse floor plan</button>
            </div>
        </section>
    @elseif($stage === 'complete')
        <section class="floor-importer__upload floor-importer__complete">
            <div class="floor-importer__upload-mark"><i data-lucide="box"></i></div>
            <div>
                <h2>{{ $mappedRooms->count() }} {{ \Illuminate\Support\Str::plural('room', $mappedRooms->count()) }} ready in 3D</h2>
                <p>{{ $plan->status === 'Published' ? 'This floor plan is published, so viewers can open these rooms.' : 'Only managers can see these rooms until the floor plan is published.' }}</p>
            </div>
            <div class="floor-importer__room-list">
                @foreach($mappedRooms as $room)
                    <div class="floor-importer__room-row" wire:key="built-room-{{ $room->id }}">
                        <div><strong>{{ $room->room_code ?: $room->code }} &middot; {{ $room->name }}</strong><small>{{ $room->floor ?: $plan->floor_label }}</small></div>
                        <a wire:navigate class="floor-importer__link-button" href="{{ route('admin.buildings.rooms.twin-3d', [$building, $room]) }}"><i data-lucide="box"></i> Open 3D</a>
                    </div>
                @endforeach
            </div>
            @error('publish')<p class="floor-importer__error">{{ $message }}</p>@enderror
            <div class="floor-importer__complete-actions">
                <button type="button" class="floor-importer__secondary" wire:click="editBoundaries"><i data-lucide="pencil"></i> Edit boundaries</button>
                <a wire:navigate class="floor-importer__secondary" href="{{ route('admin.buildings.twin', $building) }}"><i data-lucide="map"></i> Building twin</a>
                @if($plan->status !== 'Published')
                    <button type="button" class="floor-importer__primary" wire:click="publishPlan" wire:confirm="Publish this floor plan so viewers can see these rooms?" wire:loading.attr="disabled" wire:target="publishPlan"><i data-lucide="send"></i> Publish to viewers</button>
                @endif
            </div>
        </section>
    @else
        <div class="floor-importer__workspace">
            <section class="floor-importer__canvas-panel">
                <div class="floor-importer__panel-heading"><div><p class="floor-importer__eyebrow">CONTOUR WORKBENCH</p><h2>Room boundary review</h2></div><div class="floor-importer__heading-actions"><button type="button" data-redetect-rooms><i data-lucide="scan-line"></i> Detect again</button><button type="button" data-manual-room><i data-lucide="plus"></i> Draw room</button><button type="button" data-finish-room hidden><i data-lucide="check"></i> Finish room</button></div></div>
                <div class="floor-importer__feature-tools">
                    <select data-feature-room aria-label="Room for feature"><option value="">Feature room</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->room_code ?: $room->code }} &middot; {{ $room->name }}</option>@endforeach</select>
                    <button type="button" data-feature-type="door"><i data-lucide="door-open"></i> Door</button>
                    <button type="button" data-feature-type="emergency_exit"><i data-lucide="log-out"></i> Emergency exit</button>
                    <label>Angle <input data-feature-rotation type="number" min="-360" max="360" step="15" value="0"></label>
                </div>
                <div class="floor-importer__canvas-wrap">
                    <canvas data-floor-plan-canvas></canvas>
                    <img data-floor-plan-source src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }}" hidden>
                    <div class="floor-importer__processing" data-floor-plan-processing>
                        <span></span><strong>Reconstructing room geometry</strong><small>Tracing walls and separating enclosed spaces</small>
                    </div>
                </div>
                <p class="floor-importer__hint">Drag a corner to correct the outline. Use Draw room when a room was not detected: click each corner, then click the first corner, double-click or press Finish room. Esc cancels.</p>
                @if($features->isNotEmpty())
                    <div class="floor-importer__feature-list">
                        @foreach($features as $feature)
                            <span wire:key="feature-{{ $feature->id }}"><i data-lucide="{{ $feature->feature_type === 'emergency_exit' ? 'log-out' : 'door-open' }}"></i>{{ $feature->label }} &middot; {{ $feature->room?->room_code ?: $feature->room?->name }}<button type="button" title="Remove {{ $feature->label }}" aria-label="Remove {{ $feature->label }}" wire:click="deleteFeature({{ $feature->id }})" wire:confirm="Remove this {{ strtolower($feature->label) }}?"><i data-lucide="x"></i></button></span>
                        @endforeach
                    </div>
                @endif
                @error('proposals')<p class="floor-importer__error">{{ $message }}</p>@enderror
                @error('feature')<p class="floor-importer__error">{{ $message }}</p>@enderror
            </section>

            <aside class="floor-importer__review">
                <p class="floor-importer__eyebrow">ROOM ASSIGNMENT</p>
                <h2>{{ count($proposals) }} boundaries</h2>
                <p>Every outline must map to one existing room in {{ $building->name }}.</p>
                <div class="floor-importer__room-list">
                    @foreach($proposals as $index => $proposal)
                        <div class="floor-importer__room-row" wire:key="proposal-{{ $proposal['id'] }}">
                            <div><strong>Boundary {{ $index + 1 }}</strong><small>{{ str_starts_with($proposal['id'], 'saved-') ? 'Saved outline' : round($proposal['confidence'] * 100).'% confidence' }}</small></div>
                            <select data-room-assignment="{{ $proposal['id'] }}" wire:model="assignments.{{ $proposal['id'] }}"><option value="">Select room</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->room_code ?: $room->code }} &middot; {{ $room->name }}</option>@endforeach</select>
                            <button type="button" class="floor-importer__icon-button" title="Delete boundary" wire:click="deleteProposal('{{ $proposal['id'] }}')"><i data-lucide="trash-2"></i></button>
                        </div>
                    @endforeach
                </div>
                @error('assignments')<p class="floor-importer__error">{{ $message }}</p>@enderror
                @if($pendingRemovals)
                    <button type="button" class="floor-importer__secondary floor-importer__danger" wire:click="confirmRoomBoundaries([], true)" wire:loading.attr="disabled" wire:target="confirmRoomBoundaries">Remove {{ count($pendingRemovals) }} and save</button>
                @endif
                <button type="button" class="floor-importer__primary" wire:click="confirmRoomBoundaries" wire:loading.attr="disabled" wire:target="confirmRoomBoundaries" {{ count($proposals) ? '' : 'disabled' }}>Confirm rooms &amp; build 3D twin</button>
            </aside>
        </div>
    @endif
</div>

@script
<script>
(() => {
    const root = $wire.$el;
    root.addEventListener('floor-plan:proposals', event => $wire.setProposals(event.detail));
    root.addEventListener('floor-plan:feature', event => $wire.saveFeature(event.detail.type, event.detail.areaId, event.detail.x, event.detail.y, event.detail.rotation));
})();
</script>
@endscript
