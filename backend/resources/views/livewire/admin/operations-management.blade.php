<div class="apple-collection-page">
    @if($standalone)
        @php($page = $standalonePages[$tab])
        <header class="apple-page-header">
            <div>
                <h1>{{ $page['title'] }}</h1>
                <p>{{ $page['subtitle'] }}</p>
            </div>
        </header>
        @if(isset($page['item']))
            <x-admin.section-tabs :label="$page['item'].' sections'" :tabs="\App\Support\AdminNavigation::subTabs($page['item'], auth()->user(), request())" />
        @else
            <x-admin.section-tabs :label="$page['group'].' sections'" :tabs="\App\Support\AdminNavigation::tabs($page['group'], auth()->user(), request())" />
        @endif
    @else
    <header class="apple-page-header">
        <div>
            <h1>Operations Management</h1>
            <p>Manage building layouts, maintenance work, notification recipients, and report schedules.</p>
        </div>
    </header>

    <div class="apple-alert-filters apple-operations-tabs" role="tablist" aria-label="Operations sections">
        @foreach(['floor-plans' => 'Buildings & Rooms', 'asset-types' => 'Equipment kinds', 'maintenance' => 'Maintenance', 'recipients' => 'Recipients', 'scheduled-reports' => 'Scheduled Reports'] as $key => $label)
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                wire:click="$set('tab', '{{ $key }}')"
                class="apple-filter-button {{ $tab === $key ? 'is-active' : '' }}"
            >{{ $label }}</button>
        @endforeach
    </div>
    @endif

    @if($successMessage)
        <div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>
    @endif

    @if($tab === 'floor-plans')
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div>
                    <h2>Buildings &amp; Rooms</h2>
                    <p>Organise each room under its building before mapping sensors and assets.</p>
                    <small>Camera-generated layouts are planned for a future phase.</small>
                </div>
            </header>

            <div class="hierarchy-management-forms">
                <form wire:submit="saveBuilding" class="twin-management-form">
                    <h3>{{ $buildingEditId ? 'Edit Building' : 'Add Building' }}</h3>
                    <label>Building Code<input wire:model="buildingCode" placeholder="BLD-SCI">@error('buildingCode')<small>{{ $message }}</small>@enderror</label>
                    <label>Building Name<input wire:model="buildingName" placeholder="Science Block">@error('buildingName')<small>{{ $message }}</small>@enderror</label>
                    <label>Address / Block<input wire:model="buildingAddress" placeholder="Block A"></label>
                    <label>Status<select wire:model="buildingStatus"><option>Active</option><option>Inactive</option></select></label>
                    <button class="apple-primary-button" type="submit"><i data-lucide="building-2"></i>{{ $buildingEditId ? 'Save Building' : 'Add Building' }}</button>
                </form>
                <form wire:submit="saveArea" class="twin-management-form">
                    <h3>{{ $areaId ? 'Edit Room' : 'Add Room' }}</h3>
                    <small style="grid-column:1/-1">Use the room number on the door. The system code is made for you from the building and room codes, for example BLD-SCI-R01.</small>
                    <label>Building<select wire:model="buildingId"><option value="">Select building</option>@foreach($buildings as $building)<option value="{{ $building->id }}">{{ $building->name }}</option>@endforeach</select>@error('buildingId')<small>{{ $message }}</small>@enderror</label>
                    <label>Room Code<input wire:model="areaRoomCode" placeholder="R01">@error('areaRoomCode')<small>{{ $message }}</small>@enderror</label>
                    <label>Room Name<input wire:model="areaName" placeholder="Chemical Preparation Room">@error('areaName')<small>{{ $message }}</small>@enderror</label>
                    <label>Room Type<select wire:model="areaType">@foreach(['Laboratory','Storage','Server Room','Workshop','Other'] as $option)<option>{{ $option }}</option>@endforeach</select></label>
                    <label>Floor<input wire:model="areaFloor" placeholder="Ground" list="room-floor-options"><datalist id="room-floor-options">@foreach($floorLabels as $label)<option value="{{ $label }}"></option>@endforeach</datalist>@error('areaFloor')<small>{{ $message }}</small>@enderror</label>
                    <label>Status<select wire:model="areaStatus">@foreach(['Active','Restricted','Inactive'] as $option)<option>{{ $option }}</option>@endforeach</select></label>
                    <button class="apple-primary-button" type="submit"><i data-lucide="door-open"></i>{{ $areaId ? 'Save Room' : 'Add Room' }}</button>
                </form>
            </div>

            <div class="building-directory">
                @forelse($buildings as $building)
                    <article>
                        <i data-lucide="building-2"></i>
                        <div><span>{{ $building->code }}</span><h3>{{ $building->name }}</h3><p>{{ $building->address_or_block ?: 'Address not set' }}</p></div>
                        <dl><div><dt>Rooms</dt><dd>{{ $building->rooms_count }}</dd></div><div><dt>Plans</dt><dd>{{ $building->floor_plans_count }}</dd></div></dl>
                        <span class="hierarchy-status hierarchy-status--{{ strtolower($building->status) }}">{{ $building->status }}</span>
                        <div class="hierarchy-actions"><a wire:navigate href="{{ route('admin.buildings.twin', $building) }}" title="Open building twin" aria-label="Open {{ $building->name }} twin"><i data-lucide="scan-line"></i></a><a wire:navigate href="{{ route('admin.buildings.floor-plans.import', $building) }}" title="Import floor plan" aria-label="Import {{ $building->name }} floor plan"><i data-lucide="upload"></i></a><button type="button" wire:click="editBuilding({{ $building->id }})" title="Edit building" aria-label="Edit {{ $building->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deactivateBuilding({{ $building->id }})" wire:confirm="Deactivate this building while retaining its rooms and history?" title="Deactivate building" aria-label="Deactivate {{ $building->name }}"><i data-lucide="power"></i></button></div>
                    </article>
                @empty
                    <p class="apple-empty-state">No buildings created.</p>
                @endforelse
            </div>

            <div class="room-directory apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Building</th><th>Room Code</th><th>Room Name</th><th>Room Type</th><th>Floor</th><th>Assets</th><th>Sensors</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($areas as $area)
                            <tr>
                                <td data-label="Building">{{ $buildings->firstWhere('id', $area->building_id)?->name ?? 'Unassigned' }}</td>
                                <td data-label="Room Code"><b>{{ $area->room_code ?: 'Not set' }}</b><small>{{ $area->code }}</small></td>
                                <td data-label="Room Name">{{ $area->name }}</td><td data-label="Room Type">{{ $area->area_type }}</td><td data-label="Floor">{{ $area->floor ?: 'Not set' }}</td>
                                <td data-label="Assets">{{ $area->assets_count }}</td><td data-label="Sensors">{{ $area->sensor_nodes_count }}</td><td data-label="Status"><span class="hierarchy-status hierarchy-status--{{ strtolower($area->status) }}">{{ $area->status }}</span></td>
                                <td data-label="Actions"><div class="hierarchy-actions">@if($twinAreaIds->contains($area->id))<a wire:navigate href="{{ route('admin.areas.twin', $area) }}" title="Open room twin" aria-label="Open {{ $area->name }} twin"><i data-lucide="scan-line"></i></a>@endif<button type="button" wire:click="editArea({{ $area->id }})" title="Edit room" aria-label="Edit {{ $area->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deleteArea({{ $area->id }})" wire:confirm="Delete this empty room, or deactivate it if linked records exist?" title="Delete or deactivate room" aria-label="Delete or deactivate {{ $area->name }}"><i data-lucide="trash-2"></i></button></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="apple-empty-state">No rooms created.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="room-directory apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Building</th><th>Floor</th><th>Floor Plan</th><th>Mapped Rooms</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($buildingPlans as $plan)
                            <tr wire:key="building-plan-{{ $plan->id }}">
                                <td data-label="Building">{{ $plan->building?->name }}</td>
                                <td data-label="Floor">{{ $plan->floor_label ?: 'Not set' }}</td>
                                <td data-label="Floor Plan">{{ $plan->name }}</td>
                                <td data-label="Mapped Rooms">{{ $plan->mapped_rooms_count }}</td>
                                <td data-label="Status"><span class="hierarchy-status hierarchy-status--{{ $plan->isPublished() ? 'active' : 'restricted' }}">{{ $plan->isPublished() ? 'Published' : 'Draft' }}</span></td>
                                <td data-label="Actions"><div class="hierarchy-actions">
                                    <a wire:navigate href="{{ route('admin.buildings.floor-plans.import', $plan->building_id) }}" title="Edit room outlines" aria-label="Edit {{ $plan->name }} room outlines"><i data-lucide="scan-line"></i></a>
                                    @if($plan->isPublished())
                                        <button type="button" wire:click="setFloorPlanStatus({{ $plan->id }}, 'Draft')" wire:confirm="Move this floor plan back to Draft? Viewers will no longer see its rooms." title="Move to draft" aria-label="Move {{ $plan->name }} to draft"><i data-lucide="eye-off"></i></button>
                                    @else
                                        <button type="button" wire:click="setFloorPlanStatus({{ $plan->id }}, 'Published')" wire:confirm="Publish this floor plan so viewers can see its rooms?" title="Publish" aria-label="Publish {{ $plan->name }}"><i data-lucide="send"></i></button>
                                    @endif
                                </div></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="apple-empty-state">No floor plans uploaded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                @error('floorPlanStatus')<p class="apple-empty-state">{{ $message }}</p>@enderror
            </div>

            <div class="twin-management-forms twin-management-forms--supporting">
                <form wire:submit="uploadAreaPlan" class="twin-management-form"><h3>Upload building floor plan</h3><label>Building<select wire:model="planBuildingId"><option value="">Select building</option>@foreach($buildings as $building)<option value="{{ $building->id }}">{{ $building->name }}</option>@endforeach</select>@error('planBuildingId')<small>{{ $message }}</small>@enderror</label><label>Floor Label<input wire:model="planFloorLabel" placeholder="Ground">@error('planFloorLabel')<small>{{ $message }}</small>@enderror</label><label>PNG, JPG or WebP<input wire:model="planImage" type="file" accept="image/png,image/jpeg,image/webp"></label><label class="apple-operations-toggle"><input type="checkbox" wire:model="planReplacementConfirmed"><span><b>Confirm replacement</b><small>The plan goes back to Draft and is hidden from viewers until you check the markers and publish it again.</small></span></label>@error('planReplacementConfirmed')<small>{{ $message }}</small>@enderror<button class="apple-primary-button" type="submit"><i data-lucide="upload"></i>Upload Plan</button></form>
            </div>

            <form wire:submit="saveFloorPlan" class="apple-operations-form apple-operations-form--floor-plans" hidden>
                <label class="apple-operations-field">
                    <span>Name</span>
                    <input wire:model="floorPlanName" placeholder="Ground Floor" aria-invalid="{{ $errors->has('floorPlanName') ? 'true' : 'false' }}">
                    @error('floorPlanName')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Location</span>
                    <input wire:model="floorPlanLocation" placeholder="Main Laboratory" aria-invalid="{{ $errors->has('floorPlanLocation') ? 'true' : 'false' }}">
                    @error('floorPlanLocation')<small>{{ $message }}</small>@enderror
                </label>
                <button class="apple-primary-button apple-operations-submit" type="submit">
                    <i data-lucide="save"></i>{{ $floorPlanId ? 'Update' : 'Add' }} Plan
                </button>
            </form>

            <div class="apple-table-scroll" hidden>
                <table class="apple-data-table">
                    <thead><tr><th>Name</th><th>Location</th><th>Source</th><th>Zones</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($floorPlans as $plan)
                            <tr>
                                <td data-label="Name"><b>{{ $plan->name }}</b></td><td data-label="Location">{{ $plan->location }}</td><td data-label="Source">{{ ucfirst($plan->scan_source) }}</td><td data-label="Zones">{{ $plan->zones_count }}</td>
                                <td data-label="Actions"><div class="admin-actions"><button wire:click="editFloorPlan({{ $plan->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteFloorPlan({{ $plan->id }})" wire:confirm="Delete this floor plan?"><i data-lucide="trash-2"></i></button></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="apple-empty-state">No floor plans created.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($tab === 'asset-types')
        <section class="apple-data-card equipment-kinds">
            <header class="apple-inventory-heading"><div><h2>Equipment kinds</h2><p>Each kind sets the category, risk level and how its items look in 3D.</p></div></header>
            <div class="twin-management-forms twin-management-forms--supporting">
                <form wire:submit="saveAssetType" class="twin-management-form" data-help="add-type"><h3>{{ $assetTypeId ? 'Edit asset type' : 'Add asset type' }}</h3><label>Name<input wire:model="assetTypeName" placeholder="Flammable Chemical"></label><label>Category<select wire:model.live="assetTypeCategory">@foreach(['Chemical','Laboratory Equipment','Electrical / IT','Safety Equipment','General'] as $option)<option>{{ $option }}</option>@endforeach</select></label><label>Default risk<select wire:model="assetTypeRisk">@foreach(['Low','Medium','High','Critical'] as $option)<option>{{ $option }}</option>@endforeach</select></label>
                    <fieldset class="asset-type-appearance"><legend>3D appearance</legend>
                        <div class="asset-type-appearance__preview" data-asset-shape-preview data-shape="{{ $assetTypePreview['shape'] }}" data-color="{{ $assetTypePreview['color'] }}"><div wire:ignore><canvas aria-label="3D preview of {{ $assetShapes[$assetTypePreview['shape']] ?? 'asset' }}"></canvas></div>@if($assetTypePhoto && method_exists($assetTypePhoto, 'temporaryUrl'))<img src="{{ $assetTypePhoto->temporaryUrl() }}" alt="Uploaded photo">@elseif($assetTypePhotoPath)<img src="{{ Storage::url($assetTypePhotoPath) }}" alt="Saved photo">@endif</div>
                        <label>Photo of the item<input wire:model="assetTypePhoto" type="file" accept="image/png,image/jpeg,image/webp">@error('assetTypePhoto')<small>{{ $message }}</small>@enderror</label>
                        <p class="asset-type-appearance__note" wire:loading wire:target="assetTypePhoto">Recognising the photo&hellip;</p>@if($assetTypeRecognition)<p class="asset-type-appearance__note" wire:loading.remove wire:target="assetTypePhoto">{{ $assetTypeRecognition }} You can still change it below.</p>@endif
                        <label>Shape<select wire:model.live="assetTypeShape"><option value="">Automatic &middot; {{ $assetShapes[$assetTypePreview['shape']] ?? 'Generic box' }}</option>@foreach($assetShapes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('assetTypeShape')<small>{{ $message }}</small>@enderror</label>
                        @if($assetTypeShape !== '')<label>Colour<input type="color" wire:model.live.debounce.250ms="assetTypeColor">@error('assetTypeColor')<small>{{ $message }}</small>@enderror</label>@endif
                    </fieldset>
                    <button class="apple-primary-button" type="submit"><i data-lucide="tags"></i>{{ $assetTypeId ? 'Save Type' : 'Add Type' }}</button>@if($assetTypeId)<button class="apple-secondary-button" type="button" wire:click="cancelAssetTypeEdit">Cancel</button>@endif<small>{{ $assetTypes->count() }} controlled type(s)</small></form>
            </div>
            <div class="controlled-type-list"><h3>Controlled Asset Types</h3>@foreach($assetTypes as $type)<div>@php($appearance = $assetTypeAppearances[$type->id])@if($appearance['photoPath'])<img class="asset-type-thumb" src="{{ Storage::url($appearance['photoPath']) }}" alt="">@else<i class="asset-type-thumb" style="background: {{ $appearance['color'] }}"></i>@endif<span><strong>{{ $type->name }}</strong><small>{{ $type->category }} &bull; {{ $type->default_risk_level }} risk &bull; 3D: {{ $assetShapes[$appearance['shape']] }}{{ $appearance['custom'] ? '' : ' (automatic)' }}</small></span><button type="button" wire:click="editAssetType({{ $type->id }})" aria-label="Edit {{ $type->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deleteAssetType({{ $type->id }})" wire:confirm="Delete this unused asset type?" aria-label="Delete {{ $type->name }}"><i data-lucide="trash-2"></i></button></div>@endforeach</div>
        </section>
    @elseif($tab === 'maintenance')
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div><h2>Maintenance Tickets</h2><p>Track sensor inspection and repair work.</p></div>
            </header>

            <form wire:submit="saveTicket" class="apple-operations-form apple-operations-form--maintenance" data-help="add-ticket">
                <label class="apple-operations-field">
                    <span>Sensor</span>
                    <select wire:model="ticketNodeId" aria-invalid="{{ $errors->has('ticketNodeId') ? 'true' : 'false' }}">
                        <option value="">Select node</option>
                        @foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach
                    </select>
                    @error('ticketNodeId')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Title</span>
                    <input wire:model="ticketTitle" placeholder="Inspect smoke sensor" aria-invalid="{{ $errors->has('ticketTitle') ? 'true' : 'false' }}">
                    @error('ticketTitle')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Assignee</span>
                    <select wire:model="ticketAssigneeId">
                        <option value="">Unassigned</option>
                        @foreach($personnel as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                    </select>
                    @error('ticketAssigneeId')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Priority</span>
                    <select wire:model="ticketPriority">
                        @foreach(['Low','Medium','High','Critical'] as $option)<option>{{ $option }}</option>@endforeach
                    </select>
                </label>
                <label class="apple-operations-field">
                    <span>Status</span>
                    <select wire:model="ticketStatus">
                        @foreach(['Open','In Progress','Resolved','Cancelled'] as $option)<option>{{ $option }}</option>@endforeach
                    </select>
                </label>
                <button class="apple-primary-button apple-operations-submit" type="submit">
                    <i data-lucide="save"></i>{{ $ticketId ? 'Update' : 'Add' }} Ticket
                </button>
            </form>

            <div class="apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Ticket</th><th>Sensor</th><th>Priority</th><th>Status</th><th>Assignee</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($tickets as $ticket)
                            <tr>
                                <td data-label="Ticket"><b>{{ $ticket->title }}</b></td><td data-label="Sensor">{{ $ticket->sensorNode?->node_code }}</td><td data-label="Priority">{{ $ticket->priority }}</td><td data-label="Status">{{ $ticket->status }}</td><td data-label="Assignee">{{ $ticket->assignee?->full_name ?? 'Unassigned' }}</td>
                                <td data-label="Actions"><div class="admin-actions"><button wire:click="editTicket({{ $ticket->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteTicket({{ $ticket->id }})" wire:confirm="Delete this ticket?"><i data-lucide="trash-2"></i></button></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="apple-empty-state">No maintenance tickets.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($tab === 'recipients')
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div><h2>Telegram Recipients</h2><p>Recipients without a linked staff member always get alerts. Linked recipients get them only during their duty shift.</p></div>
            </header>

            <form wire:submit="saveRecipient" class="apple-operations-form apple-operations-form--recipients" data-help="add-recipient">
                <label class="apple-operations-field">
                    <span>Name</span>
                    <input wire:model="recipientName" placeholder="Emergency team" aria-invalid="{{ $errors->has('recipientName') ? 'true' : 'false' }}">
                    @error('recipientName')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Telegram Chat ID</span>
                    <input wire:model="recipientChatId" placeholder="-100123456789" aria-invalid="{{ $errors->has('recipientChatId') ? 'true' : 'false' }}">
                    @error('recipientChatId')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Linked staff member</span>
                    <select wire:model="recipientUserId">
                        <option value="">None (always notified)</option>
                        @foreach($recipientStaff as $staff)<option value="{{ $staff->id }}">{{ $staff->full_name }} (only while on duty)</option>@endforeach
                    </select>
                    @error('recipientUserId')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Minimum severity</span>
                    <select wire:model="recipientMinimumSeverity">
                        @foreach(['Low','Warning','High','Critical'] as $option)<option>{{ $option }}</option>@endforeach
                    </select>
                </label>
                <label class="apple-operations-toggle">
                    <input type="checkbox" wire:model="recipientEscalationsOnly">
                    <span><b>Escalations only</b><small>Receive escalated alerts only</small></span>
                </label>
                <label class="apple-operations-toggle">
                    <input type="checkbox" wire:model="recipientActive">
                    <span><b>Active</b><small>Allow Telegram notifications</small></span>
                </label>
                <button class="apple-primary-button apple-operations-submit" type="submit">
                    <i data-lucide="save"></i>{{ $recipientId ? 'Update' : 'Add' }} Recipient
                </button>
            </form>

            <div class="apple-table-scroll">
                @error('recipientTest')<p class="apple-form-error" style="margin:0 24px 8px">{{ $message }}</p>@enderror
                <table class="apple-data-table">
                    <thead><tr><th>Name</th><th>Minimum Severity</th><th>Mode</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($recipients as $recipient)
                            <tr>
                                <td data-label="Name"><b>{{ $recipient->display_name }}</b></td><td data-label="Minimum Severity">{{ $recipient->minimum_severity }}</td><td data-label="Mode">{{ $recipient->receive_escalations_only ? 'Escalations only' : ($recipient->user ? 'While '.$recipient->user->full_name.' is on duty' : 'All matching alerts') }}</td><td data-label="Status">{{ $recipient->is_active ? 'Active' : 'Inactive' }}</td>
                                <td data-label="Actions"><div class="admin-actions"><button wire:click="sendTestMessage({{ $recipient->id }})" title="Send a test message" aria-label="Send a test message to {{ $recipient->display_name }}"><i data-lucide="send"></i></button><button wire:click="editRecipient({{ $recipient->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteRecipient({{ $recipient->id }})" wire:confirm="Delete this recipient?"><i data-lucide="trash-2"></i></button></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="apple-empty-state">No notification recipients.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div><h2>Scheduled Reports</h2><p>Generate traceable PDF or CSV report artifacts on a schedule.</p></div>
            </header>

            <form wire:submit="saveScheduledReport" class="apple-operations-form apple-operations-form--scheduled-reports" data-help="add-schedule">
                <label class="apple-operations-field">
                    <span>Name</span>
                    <input wire:model="reportName" placeholder="Weekly safety summary" aria-invalid="{{ $errors->has('reportName') ? 'true' : 'false' }}">
                    @error('reportName')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Frequency</span>
                    <select wire:model="reportFrequency"><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select>
                </label>
                <label class="apple-operations-field">
                    <span>Format</span>
                    <select wire:model="reportFormat"><option value="pdf">PDF</option><option value="excel">CSV (opens in Excel)</option></select>
                </label>
                <label class="apple-operations-field">
                    <span>Recipient email</span>
                    <input wire:model="reportEmail" type="email" placeholder="safety@example.com" aria-invalid="{{ $errors->has('reportEmail') ? 'true' : 'false' }}">
                    @error('reportEmail')<small>{{ $message }}</small>@enderror
                </label>
                <label class="apple-operations-field">
                    <span>Sensor</span>
                    <select wire:model="reportNodeId">
                        <option value="">All nodes</option>
                        @foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach
                    </select>
                </label>
                <label class="apple-operations-toggle">
                    <input type="checkbox" wire:model="reportActive">
                    <span><b>Active</b><small>Generate reports on schedule</small></span>
                </label>
                <button class="apple-primary-button apple-operations-submit" type="submit">
                    <i data-lucide="save"></i>{{ $scheduledReportId ? 'Update' : 'Add' }} Schedule
                </button>
            </form>

            <div class="apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Name</th><th>Frequency</th><th>Format</th><th>Recipient</th><th>Last Run</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($scheduledReports as $report)
                            <tr>
                                <td data-label="Name"><b>{{ $report->name }}</b></td><td data-label="Frequency">{{ ucfirst($report->frequency) }}</td><td data-label="Format">{{ $report->format === 'excel' ? 'CSV' : 'PDF' }}</td><td data-label="Recipient">{{ $report->recipient_email }}</td><td data-label="Last Run">{{ match($report->runs->first()?->status) { 'sent' => 'Emailed', 'generated' => 'Generated (mail preview only)', 'failed' => 'Failed', 'running' => 'Running', default => 'Not run' } }}</td>
                                <td data-label="Actions"><div class="admin-actions"><button wire:click="editScheduledReport({{ $report->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteScheduledReport({{ $report->id }})" wire:confirm="Delete this schedule?"><i data-lucide="trash-2"></i></button></div></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="apple-empty-state">No scheduled reports.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</div>
