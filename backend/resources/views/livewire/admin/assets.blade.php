<div class="apple-collection-page">
    <header class="apple-page-header"><div><h1>Asset Inventory</h1><p>Manage and monitor high-value physical assets and their linked sensors.</p></div></header>
    <section class="apple-summary-grid apple-asset-summary">
        <article><span><i data-lucide="package"></i></span><p>Total Active Assets</p><strong>{{ $assetCount }}</strong></article>
        <article><span class="is-danger"><i data-lucide="triangle-alert"></i></span><p>Assets at Risk</p><strong class="is-danger">{{ $atRiskAssetCount }}</strong><small>requiring immediate attention</small></article>
    </section>
    <nav class="apple-lab-switcher" aria-label="Laboratory inventories">
        <button type="button" wire:click="$set('lab', 'All')" class="{{ $lab === 'All' ? 'is-active' : '' }}"><i data-lucide="building-2"></i><span>All Labs<small>{{ $assetCount }} assets</small></span></button>
        @foreach($labSummaries as $summary)
            <button type="button" wire:click="$set('lab', '{{ $summary->location }}')" class="{{ $lab === $summary->location ? 'is-active' : '' }}"><i data-lucide="flask-conical"></i><span>{{ $summary->location }}<small>{{ $summary->total }} assets</small></span></button>
        @endforeach
    </nav>
    <div class="apple-table-controls">
        <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" placeholder="Search asset name or location..."></label>
        <select class="apple-filter-select" wire:model.live="category" aria-label="Asset category"><option>All</option>@foreach($categories as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
        <select class="apple-filter-select" wire:model.live="status" aria-label="Asset status"><option>All</option>@foreach(['Active', 'At Risk', 'Critical', 'Maintenance', 'Inactive'] as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
        <button class="apple-primary-button" wire:click="create"><i data-lucide="plus"></i>Add Asset</button>
    </div>
    <section class="apple-data-card">
        <header class="apple-inventory-heading"><div><h2>{{ $lab === 'All' ? 'All laboratories' : $lab }} inventory</h2><p>{{ $category === 'All' ? 'All categories' : $category }} &middot; {{ $assets->count() }} visible assets</p></div></header>
        <div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Asset Name</th><th>Category</th><th>Lab / Area</th><th>Linked Sensor</th><th>Est. Value</th><th>Status</th><th>Actions</th></tr></thead><tbody>
            @forelse($assets as $asset)
                <tr wire:key="asset-{{ $asset->id }}" class="{{ in_array($asset->display_status, ['At Risk', 'Critical']) ? 'is-risk' : '' }}">
                    <td><b>{{ $asset->asset_name }}</b></td><td>{{ $asset->asset_type }}</td><td>{{ $asset->location }}</td>
                    <td><span class="apple-sensor-chip"><i data-lucide="radio-tower"></i>{{ $asset->sensorNode?->node_code ?? '--' }}</span></td>
                    <td>RM {{ number_format($asset->estimated_value, 2) }}</td>
                    <td><span class="apple-table-status {{ $asset->display_status === 'Active' ? 'is-ok' : 'is-risk' }}">{{ $asset->display_status }}</span></td>
                    <td><button wire:click="edit({{ $asset->id }})" aria-label="Edit {{ $asset->asset_name }}"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="delete({{ $asset->id }})" wire:confirm="Delete this asset?" aria-label="Delete {{ $asset->asset_name }}"><i data-lucide="trash-2"></i></button></td>
                </tr>
            @empty
                <tr><td colspan="7" class="apple-empty-state">No assets match this laboratory and category.</td></tr>
            @endforelse
        </tbody></table></div><footer>Showing {{ $assets->count() }} asset(s)</footer>
    </section>
    @if($showForm)
        <div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer">
            <header><div><h2>{{ $editingId ? 'Edit Asset' : 'Add Asset' }}</h2><p>Place every asset in a laboratory and a clear category.</p></div><button type="button" wire:click="$set('showForm', false)" aria-label="Close asset form"><i data-lucide="x"></i></button></header>
            <form wire:submit="save">
                <label>Asset Name<input wire:model="assetName">@error('assetName')<small>{{ $message }}</small>@enderror</label>
                <label>Lab / Area<select wire:model.live="areaId"><option value="">Select area</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->name }} &middot; {{ $area->code }}</option>@endforeach</select>@error('areaId')<small>{{ $message }}</small>@enderror</label>
                <label>Asset Type<select wire:model="assetTypeId"><option value="">Select type</option>@foreach($assetTypes as $type)<option value="{{ $type->id }}">{{ $type->category }} &middot; {{ $type->name }}</option>@endforeach</select>@error('assetTypeId')<small>{{ $message }}</small>@enderror</label>
                <label>Sensor Node<select wire:model="nodeId"><option value="">Select node</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }} &middot; {{ $node->location }}</option>@endforeach</select>@error('nodeId')<small>{{ $message }}</small>@enderror</label>
                <label>Estimated Value (RM)<input wire:model="estimatedValue" type="number" step="0.01">@error('estimatedValue')<small>{{ $message }}</small>@enderror</label>
                <label>Asset Status<select wire:model="assetStatus"><option>Active</option><option>Maintenance</option><option>Inactive</option></select></label>
                <div><button class="apple-filter-button" type="button" wire:click="$set('showForm', false)">Cancel</button><button type="submit" class="apple-primary-button" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save Asset</span><span wire:loading wire:target="save">Saving...</span></button></div>
            </form>
        </aside></div>
    @endif
</div>
