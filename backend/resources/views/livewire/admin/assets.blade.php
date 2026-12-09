<div class="apple-collection-page">
    <header class="apple-page-header"><div><h1>All equipment</h1><p>Every item in every room, what it is worth and which sensor watches it. You can also add items straight from a room page.</p></div></header>
    <x-admin.section-tabs label="Places sections" :tabs="\App\Support\AdminNavigation::tabs('Places', auth()->user(), request())" />
    <section class="apple-summary-grid apple-asset-summary">
        <article><span><i data-lucide="package"></i></span><p>Equipment in use</p><strong>{{ $assetCount }}</strong></article>
        <article><span class="is-danger"><i data-lucide="triangle-alert"></i></span><p>Equipment at risk</p><strong class="is-danger">{{ $atRiskAssetCount }}</strong><small>requiring immediate attention</small></article>
    </section>
    <nav class="apple-lab-switcher" aria-label="Building inventories">
        <button type="button" wire:click="$set('buildingId', null)" class="{{ $buildingId === null ? 'is-active' : '' }}"><i data-lucide="building-2"></i><span>All Buildings<small>{{ $assetCount }} assets</small></span></button>
        @foreach($buildings as $building)
            <button type="button" wire:click="$set('buildingId', {{ $building->id }})" class="{{ $buildingId === $building->id ? 'is-active' : '' }}"><i data-lucide="building-2"></i><span>{{ $building->name }}<small>{{ $building->rooms_count }} rooms</small></span></button>
        @endforeach
    </nav>
    @if($storageWarning)<div class="apple-action-warning chemical-warning" role="alert"><i data-lucide="triangle-alert"></i><span>{{ $storageWarning }}</span><button type="button" wire:click="$set('storageWarning', null)" aria-label="Close"><i data-lucide="x"></i></button></div>@endif
    @if($storageClashes->isNotEmpty())
        @php($pairs = $storageClashes->sum(fn (array $item) => count($item['clashes'])))
        <details class="apple-data-card chemical-storage" data-help="chemical-storage" @if($pairs <= 6) open @endif>
            <summary><span class="chemical-storage__icon"><i data-lucide="flask-conical"></i></span><span><b>{{ $pairs }} {{ $pairs === 1 ? 'pair' : 'pairs' }} of chemicals stored together that should be kept apart</b><small>In {{ $storageClashes->count() }} {{ str('room')->plural($storageClashes->count()) }}. Worked out from the names of the items, so name chemicals the way they appear on the label.</small></span></summary>
            @foreach($storageClashes as $item)
                <section wire:key="clash-room-{{ $item['room']->id }}">
                    <h3>{{ $item['room']->name }}@if($item['room']->room_code) <small>{{ $item['room']->room_code }}</small>@endif</h3>
                    <x-admin.chemical-clashes :clashes="$item['clashes']" />
                </section>
            @endforeach
        </details>
    @endif
    <div class="apple-table-controls admin-toolbar">
        <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" placeholder="Search equipment or room..."></label>
        <select class="apple-filter-select" wire:model.live="roomId" aria-label="Room"><option value="">All rooms</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->name }}</option>@endforeach</select>
        <select class="apple-filter-select" wire:model.live="category" aria-label="Category"><option value="All">All categories</option>@foreach($categories as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
        <select class="apple-filter-select" wire:model.live="assetTypeId" aria-label="Type"><option value="">All types</option>@foreach($assetTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select>
        <select class="apple-filter-select" wire:model.live="status" aria-label="Status"><option value="All">All statuses</option>@foreach(['Active', 'At Risk', 'Critical', 'Maintenance', 'Inactive'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
        <button class="apple-primary-button" wire:click="create" data-help="add-equipment"><i data-lucide="plus"></i>Add equipment</button>
    </div>
    <section class="apple-data-card">
        <header class="apple-inventory-heading"><div><p class="asset-hierarchy-breadcrumb">All Buildings @if($buildingId) / {{ $buildings->firstWhere('id', $buildingId)?->name }} @endif @if($roomId) / {{ $areas->firstWhere('id', $roomId)?->name }} @endif</p><h2>Equipment list</h2><p>{{ $category === 'All' ? 'All categories' : $category }} &middot; {{ $assets->count() }} visible assets</p></div><div class="asset-view-switcher" role="group" aria-label="Asset view"><button type="button" wire:click="$set('viewMode', 'table')" class="{{ $viewMode === 'table' ? 'is-active' : '' }}"><i data-lucide="table-2"></i>Table</button><button type="button" wire:click="$set('viewMode', 'tree')" class="{{ $viewMode === 'tree' ? 'is-active' : '' }}"><i data-lucide="network"></i>Tree</button></div>@if($removedAssetCount || $showDeleted)<button type="button" class="apple-filter-button" wire:click="$toggle('showDeleted')"><i data-lucide="{{ $showDeleted ? 'eye-off' : 'eye' }}"></i>{{ $showDeleted ? 'Hide removed' : 'Show removed ('.$removedAssetCount.')' }}</button>@endif</header>
        @if($viewMode === 'table')
        <div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Item</th><th>Category</th><th>Asset Type</th><th>Room</th><th>Linked Sensor</th><th>Est. Value</th><th>Status</th><th>Actions</th></tr></thead><tbody>
            @forelse($assets as $asset)
                <tr wire:key="asset-{{ $asset->id }}" class="{{ in_array($asset->display_status, ['At Risk', 'Critical']) ? 'is-risk' : '' }}">
                    <td data-label="Item"><div class="apple-table-value"><b>{{ $asset->asset_name }}</b><small class="apple-table-secondary">{{ $asset->asset_code ?? 'Legacy item' }}</small></div></td><td data-label="Category">{{ $asset->assetType?->category ?? $asset->asset_type }}</td><td data-label="Asset Type">{{ $asset->assetType?->name ?? $asset->asset_type }}</td><td data-label="Room"><div class="apple-table-value">@if(isset($roomLinks[$asset->area_id]))<a wire:navigate class="apple-room-link" href="{{ $roomLinks[$asset->area_id] }}">{{ $asset->area?->name }}</a>@else<b>{{ $asset->area?->name ?? $asset->location }}</b>@endif<small>{{ $asset->building_name }}</small></div></td>
                    <td data-label="Linked Sensor"><span class="apple-sensor-chip"><i data-lucide="radio-tower"></i>{{ $asset->sensorNode?->node_code ?? '--' }}</span></td>
                    <td data-label="Est. Value">RM {{ number_format($asset->estimated_value, 2) }}</td>
                    {{-- The item's own state, and separately whether its sensor has an open alert: a fire nearby is not the item being broken. --}}
                    <td data-label="Status"><span class="apple-table-status {{ $asset->asset_status === 'Active' ? 'is-ok' : 'is-warn' }}">{{ $asset->asset_status === 'Active' ? 'In use' : $asset->asset_status }}</span>@if(in_array($asset->display_status, ['Critical', 'At Risk'], true))<span class="apple-table-status is-risk asset-alert-chip">{{ $asset->display_status === 'Critical' ? 'Fire alert on its sensor' : 'Alert on its sensor' }}</span>@endif</td>
                    <td data-label="Actions"><div class="admin-actions">@if($asset->trashed())<button class="apple-filter-button" wire:click="restore({{ $asset->id }})" aria-label="Restore {{ $asset->asset_name }}">Restore</button>@else<button class="admin-icon-button" wire:click="edit({{ $asset->id }})" aria-label="Edit {{ $asset->asset_name }}" title="Edit asset"><i data-lucide="pencil"></i></button><button class="admin-icon-button is-danger" wire:click="delete({{ $asset->id }})" wire:confirm="Remove {{ $asset->asset_name }}? You can bring it back with Show removed." aria-label="Delete {{ $asset->asset_name }}" title="Delete asset"><i data-lucide="trash-2"></i></button>@endif</div></td>
                </tr>
            @empty
                <tr><td colspan="8" class="apple-empty-state">No assets match this building, room and category.</td></tr>
            @endforelse
        </tbody></table></div>
        @else
            <div class="asset-taxonomy-tree">
                @forelse($taxonomyGroups as $categoryName => $types)
                    @php($categoryType = $types->flatten()->first()?->assetType)
                    <section>
                        <header><span>{{ $categoryType?->category_code ?? 'LEGACY' }}</span><h3>{{ $categoryName }}</h3><small>{{ $types->flatten()->count() }} item(s)</small></header>
                        @foreach($types as $typeName => $items)
                            @php($treeType = $items->first()?->assetType)
                            <article>
                                <div><span>{{ $treeType?->type_code ?? 'LEGACY-TYPE' }}</span><strong>{{ $typeName }}</strong></div>
                                <ul>
                                    @foreach($items as $asset)
                                        <li><span>{{ $asset->asset_code ?? 'Legacy item' }}</span><b>{{ $asset->asset_name }}</b><small>{{ $asset->area?->name ?? $asset->location }}</small><div class="admin-actions">@if($asset->trashed())<button class="apple-filter-button" wire:click="restore({{ $asset->id }})" aria-label="Restore {{ $asset->asset_name }}">Restore</button>@else<button class="admin-icon-button" wire:click="edit({{ $asset->id }})" aria-label="Edit {{ $asset->asset_name }}" title="Edit asset"><i data-lucide="pencil"></i></button><button class="admin-icon-button is-danger" wire:click="delete({{ $asset->id }})" wire:confirm="Remove {{ $asset->asset_name }}? You can bring it back with Show removed." aria-label="Delete {{ $asset->asset_name }}" title="Delete asset"><i data-lucide="trash-2"></i></button>@endif</div></li>
                                    @endforeach
                                </ul>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <p class="apple-empty-state">No assets match this building, room and category.</p>
                @endforelse
            </div>
        @endif
        <footer>Showing {{ $assets->count() }} asset(s)</footer>
    </section>
    @if($showForm)
        <div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer">
            <header><div><h2>{{ $editingId ? 'Edit Asset' : 'Add Asset' }}</h2><p>Assign the building, room, asset type and linked sensor in order.</p></div><button type="button" wire:click="$set('showForm', false)" aria-label="Close asset form"><i data-lucide="x"></i></button></header>
            <form wire:submit="save">
                <label>Asset Name<input wire:model="assetName">@error('assetName')<small>{{ $message }}</small>@enderror</label>
                <label>Building<select wire:model.live="buildingId"><option value="">Select building</option>@foreach($buildings as $building)<option value="{{ $building->id }}">{{ $building->name }}</option>@endforeach</select>@error('buildingId')<small>{{ $message }}</small>@enderror</label>
                <label>Room<select wire:model.live="areaId"><option value="">Select room</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->room_code }} &middot; {{ $area->name }}</option>@endforeach</select>@error('areaId')<small>{{ $message }}</small>@enderror</label>
                <label>Category<select wire:model.live="assetCategory"><option value="">Select category</option>@foreach($categories as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>@error('assetCategory')<small>{{ $message }}</small>@enderror</label>
                <label>Asset Type<select wire:model="assetTypeId" @disabled($assetCategory === '')><option value="">Select type</option>@foreach($formAssetTypes as $type)<option value="{{ $type->id }}">{{ $type->type_code }} &middot; {{ $type->name }}</option>@endforeach</select>@error('assetTypeId')<small>{{ $message }}</small>@enderror</label>
                <label>Sensor Node<select wire:model="nodeId"><option value="">Select node</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }} &middot; {{ $node->location }}</option>@endforeach</select>@error('nodeId')<small>{{ $message }}</small>@enderror</label>
                <label>Estimated Value (RM)<input wire:model="estimatedValue" type="number" step="0.01">@error('estimatedValue')<small>{{ $message }}</small>@enderror</label>
                <label>What's inside <small>(chemicals and amounts)</small><input wire:model="contents" placeholder="e.g. Ethanol 4 L, Acetone 2 L">@error('contents')<small>{{ $message }}</small>@enderror</label>
                <label>Bought on<input wire:model="purchaseDate" type="date">@error('purchaseDate')<small>{{ $message }}</small>@enderror</label>
                <label>Asset Status<select wire:model="assetStatus"><option>Active</option><option>Maintenance</option><option>Inactive</option></select></label>
                <div><button class="apple-filter-button" type="button" wire:click="$set('showForm', false)">Cancel</button><button type="submit" class="apple-primary-button" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save Asset</span><span wire:loading wire:target="save">Saving...</span></button></div>
            </form>
        </aside></div>
    @endif
</div>
