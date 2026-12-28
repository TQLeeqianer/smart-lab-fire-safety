<div class="apple-collection-page places-page">
    <header class="apple-page-header">
        <div>
            <h1>Places</h1>
            <p>Every building and its rooms. Open a building to see its floor plan and what is in each room.</p>
        </div>
        @if($canManage && ! $addingBuilding)<button type="button" class="apple-primary-button" wire:click="openAddBuilding" data-help="add-building"><i data-lucide="plus"></i>Add building</button>@endif
    </header>

    @if($canManage && $addingBuilding)
        <section class="apple-data-card places-add-building" data-places-add-building>
            <form wire:submit="saveBuilding" class="twin-management-form">
                <h3>New building</h3>
                <small style="grid-column:1/-1">Give it a name and a short code. Next you will add its rooms and floor plan on the building's own page.</small>
                <label>Building Name<input wire:model="buildingName" placeholder="Science Block" autofocus>@error('buildingName')<small>{{ $message }}</small>@enderror</label>
                <label>Building Code<input wire:model="buildingCode" placeholder="BLD-SCI">@error('buildingCode')<small>{{ $message }}</small>@enderror</label>
                <label>Address / Block<input wire:model="buildingAddress" placeholder="Block A"></label>
                <div class="places-add-building__actions">
                    <button type="button" class="apple-secondary-button" wire:click="closeAddBuilding">Cancel</button>
                    <button class="apple-primary-button" type="submit"><i data-lucide="building-2"></i>Create and add rooms</button>
                </div>
            </form>
        </section>
    @endif

    @if($successMessage)<div class="apple-action-success" role="status"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @if($removeError)<div class="apple-action-error" role="alert"><i data-lucide="circle-alert"></i>{{ $removeError }}</div>@endif

    <x-admin.section-tabs label="Places sections" :tabs="\App\Support\AdminNavigation::tabs('Places', auth()->user(), request())" />

    @if($buildings->isEmpty())
        <x-admin.next-step icon="building-2" title="Add your first building" :action-url="$canManage ? route('admin.places', ['add' => 1]) : null" action-label="Add building">Then add its rooms and upload its floor plan, all on the building's page.</x-admin.next-step>
    @endif

    @if($canManage && ($removedCount || $showRemoved))<div class="places-removed-toggle"><button type="button" class="apple-filter-button" wire:click="$toggle('showRemoved')"><i data-lucide="{{ $showRemoved ? 'eye-off' : 'eye' }}"></i>{{ $showRemoved ? 'Hide removed' : 'Show removed ('.$removedCount.')' }}</button></div>@endif

    <div class="places-grid">
        @foreach($buildings as ['building' => $building, 'progress' => $progress])
            @php($alertRooms = count($progress['alertRoomIds']))
            <article class="places-card {{ $alertRooms ? 'is-alert' : '' }} {{ $building->status === 'Inactive' ? 'is-removed' : '' }}" wire:key="building-{{ $building->id }}">
                <header>
                    <div>
                        <span class="places-card__code">{{ $building->code }}</span>
                        <h2><a wire:navigate href="{{ route('admin.buildings.twin', $building) }}">{{ $building->name }}</a></h2>
                        <p>{{ $building->address_or_block ?: 'Address not set' }}</p>
                    </div>
                    @if($alertRooms)
                        <span class="places-status is-danger">Alert in {{ $alertRooms }} {{ str('room')->plural($alertRooms) }}</span>
                    @elseif($progress['complete'])
                        <span class="places-status is-success">{{ $progress['unwatched'] ? 'No open alerts' : 'All clear' }}</span>
                    @else
                        <span class="places-status is-warning">Setting up</span>
                    @endif
                </header>

                <dl class="places-card__stats">
                    <div><dt>Floors</dt><dd>{{ $progress['floors'] }}</dd></div>
                    <div><dt>Rooms</dt><dd>{{ $progress['rooms'] }}</dd></div>
                    <div><dt>Sensors</dt><dd>{{ $progress['sensors'] }}</dd></div>
                    <div><dt>Equipment</dt><dd>{{ $progress['equipment'] }}</dd></div>
                </dl>

                <div class="places-progress" aria-label="Setup progress">
                    <div class="places-progress__label"><b>Setup</b><span>{{ $progress['done'] }} of {{ $progress['total'] }} steps done</span></div>
                    <ol class="places-progress__steps">
                        @foreach($progress['steps'] as $step)
                            <li class="{{ $step['done'] ? 'is-done' : '' }}" title="{{ $step['detail'] }}"><i data-lucide="{{ $step['done'] ? 'circle-check' : 'circle-dashed' }}" aria-hidden="true"></i>{{ $step['label'] }}</li>
                        @endforeach
                    </ol>
                </div>

                @if($progress['unwatched'])<p class="building-unwatched" role="note"><i data-lucide="radio-tower" aria-hidden="true"></i><span>No sensor in {{ implode(', ', $progress['unwatched']) }}.</span></p>@endif
                @if($progress['next'])
                    <p class="places-card__next"><i data-lucide="circle-alert" aria-hidden="true"></i><span><b>Next:</b> {{ $progress['next']['title'] }}</span>@if($progress['next']['url'])<a wire:navigate href="{{ $progress['next']['url'] }}">{{ $progress['next']['label'] }}</a>@endif</p>
                @endif

                <footer>
                    <a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.twin', $building) }}">Open building<i data-lucide="arrow-right"></i></a>
                    @if($canManage)<a wire:navigate class="apple-secondary-button" href="{{ route('admin.buildings.twin', $building) }}#rooms">Edit rooms</a>@endif
                    @if($canManage)
                        @if($building->status === 'Inactive')
                            <button type="button" class="apple-secondary-button places-card__restore" wire:click="restoreBuilding({{ $building->id }})" aria-label="Bring back {{ $building->name }}"><i data-lucide="rotate-ccw"></i>Bring back</button>
                        @else
                            <button type="button" class="places-card__remove" wire:click="removeBuilding({{ $building->id }})" wire:confirm="Remove {{ $building->name }}? An empty building is deleted. A building with rooms is hidden and keeps its rooms, equipment and history, so you can bring it back." aria-label="Remove {{ $building->name }}" title="Remove building"><i data-lucide="trash-2"></i></button>
                        @endif
                    @endif
                </footer>
            </article>
        @endforeach
    </div>
</div>
