<div class="apple-collection-page">
    <header class="apple-page-header">
        <div>
            <h1>Operations Management</h1>
            <p>Manage building layouts, maintenance work, notification recipients, and report schedules.</p>
        </div>
    </header>

    <div class="apple-alert-filters" role="tablist" aria-label="Operations sections">
        @foreach(['floor-plans' => 'Labs & Areas', 'maintenance' => 'Maintenance', 'recipients' => 'Recipients', 'scheduled-reports' => 'Scheduled Reports'] as $key => $label)
            <button
                type="button"
                role="tab"
                aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                wire:click="$set('tab', '{{ $key }}')"
                class="apple-filter-button {{ $tab === $key ? 'is-active' : '' }}"
            >{{ $label }}</button>
        @endforeach
    </div>

    @if($successMessage)
        <div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>
    @endif

    @if($tab === 'floor-plans')
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div>
                    <h2>Labs &amp; Areas</h2>
                    <p>Controlled locations, Floor Plans, sensors, and assets for the 2.5D Digital Twin.</p>
                    <small>Camera-generated layouts are planned for a future phase.</small>
                </div>
            </header>

            <div class="twin-management-forms">
                <form wire:submit="saveArea" class="twin-management-form"><h3>{{ $areaId ? 'Edit area' : 'Add area' }}</h3><label>Code<input wire:model="areaCode" placeholder="LAB-01"></label><label>Name<input wire:model="areaName" placeholder="Main Laboratory"></label><label>Type<select wire:model="areaType">@foreach(['Laboratory','Storage','Server Room','Workshop','Other'] as $option)<option>{{ $option }}</option>@endforeach</select></label><label>Building<input wire:model="areaBuilding" placeholder="Block A"></label><label>Floor<input wire:model="areaFloor" placeholder="Ground"></label><label>Status<select wire:model="areaStatus">@foreach(['Active','Restricted','Inactive'] as $option)<option>{{ $option }}</option>@endforeach</select></label><button class="apple-primary-button" type="submit"><i data-lucide="save"></i>{{ $areaId ? 'Save Area' : 'Add Area' }}</button></form>
                <form wire:submit="saveAssetType" class="twin-management-form"><h3>{{ $assetTypeId ? 'Edit asset type' : 'Add asset type' }}</h3><label>Name<input wire:model="assetTypeName" placeholder="Flammable Chemical"></label><label>Category<select wire:model="assetTypeCategory">@foreach(['Chemical','Laboratory Equipment','Electrical / IT','Safety Equipment','General'] as $option)<option>{{ $option }}</option>@endforeach</select></label><label>Default risk<select wire:model="assetTypeRisk">@foreach(['Low','Medium','High','Critical'] as $option)<option>{{ $option }}</option>@endforeach</select></label><button class="apple-primary-button" type="submit"><i data-lucide="tags"></i>{{ $assetTypeId ? 'Save Type' : 'Add Type' }}</button><small>{{ $assetTypes->count() }} controlled type(s)</small></form>
                <form wire:submit="uploadAreaPlan" class="twin-management-form"><h3>Upload floor plan</h3><label>Area<select wire:model="planAreaId"><option value="">Select area</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->name }}</option>@endforeach</select></label><label>PNG, JPG or WebP<input wire:model="planImage" type="file" accept="image/png,image/jpeg,image/webp"></label><label class="apple-operations-toggle"><input type="checkbox" wire:model="planReplacementConfirmed"><span><b>Confirm replacement</b><small>Existing markers may need alignment after the image changes.</small></span></label>@error('planReplacementConfirmed')<small>{{ $message }}</small>@enderror<button class="apple-primary-button" type="submit"><i data-lucide="upload"></i>Upload Plan</button></form>
            </div>
            <div class="area-directory">@forelse($areas as $area)@php($areaPlan = $area->floorPlans->first())<article><header><div><span>{{ $area->code }}</span><h3>{{ $area->name }}</h3><p>{{ $area->area_type }} &bull; {{ $area->building ?: 'Building not set' }} &bull; {{ $area->status }}</p></div><span class="area-plan-status">{{ $areaPlan?->status ?? 'No Plan' }}</span></header><dl><div><dt>Assets</dt><dd>{{ $area->assets_count }}</dd></div><div><dt>Sensors</dt><dd>{{ $area->sensor_nodes_count }}</dd></div><div><dt>Online</dt><dd>{{ $area->sensorNodes->where('computed_health_status', 'Online')->count() }}</dd></div></dl><div class="area-card-actions">@if($areaPlan)<a class="apple-primary-button" wire:navigate href="{{ route('admin.areas.twin', $area) }}"><i data-lucide="scan-line"></i>Open Twin</a>@if($areaPlan->status !== 'Published')<button type="button" wire:click="setFloorPlanStatus({{ $areaPlan->id }}, 'Published')" wire:confirm="Publish this layout for dashboard and mobile viewers?" aria-label="Publish {{ $area->name }}"><i data-lucide="send"></i></button>@else<button type="button" wire:click="setFloorPlanStatus({{ $areaPlan->id }}, 'Ready')" aria-label="Unpublish {{ $area->name }}"><i data-lucide="eye-off"></i></button>@endif@endif<button type="button" wire:click="editArea({{ $area->id }})" aria-label="Edit {{ $area->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deleteArea({{ $area->id }})" wire:confirm="Delete this empty area?" aria-label="Delete {{ $area->name }}"><i data-lucide="trash-2"></i></button></div></article>@empty<p class="apple-empty-state">No labs or areas created.</p>@endforelse</div>
            <div class="controlled-type-list"><h3>Controlled Asset Types</h3>@foreach($assetTypes as $type)<div><span><strong>{{ $type->name }}</strong><small>{{ $type->category }} &bull; {{ $type->default_risk_level }} risk</small></span><button type="button" wire:click="editAssetType({{ $type->id }})" aria-label="Edit {{ $type->name }}"><i data-lucide="pencil"></i></button><button type="button" wire:click="deleteAssetType({{ $type->id }})" wire:confirm="Delete this unused asset type?" aria-label="Delete {{ $type->name }}"><i data-lucide="trash-2"></i></button></div>@endforeach</div>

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
                                <td><b>{{ $plan->name }}</b></td><td>{{ $plan->location }}</td><td>{{ ucfirst($plan->scan_source) }}</td><td>{{ $plan->zones_count }}</td>
                                <td><button wire:click="editFloorPlan({{ $plan->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteFloorPlan({{ $plan->id }})" wire:confirm="Delete this floor plan?"><i data-lucide="trash-2"></i></button></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="apple-empty-state">No floor plans created.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif($tab === 'maintenance')
        <section class="apple-data-card">
            <header class="apple-inventory-heading">
                <div><h2>Maintenance Tickets</h2><p>Track sensor inspection and repair work.</p></div>
            </header>

            <form wire:submit="saveTicket" class="apple-operations-form apple-operations-form--maintenance">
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
                                <td><b>{{ $ticket->title }}</b></td><td>{{ $ticket->sensorNode?->node_code }}</td><td>{{ $ticket->priority }}</td><td>{{ $ticket->status }}</td><td>{{ $ticket->assignee?->full_name ?? 'Unassigned' }}</td>
                                <td><button wire:click="editTicket({{ $ticket->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteTicket({{ $ticket->id }})" wire:confirm="Delete this ticket?"><i data-lucide="trash-2"></i></button></td>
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
                <div><h2>Telegram Recipients</h2><p>Control who receives emergency notifications.</p></div>
            </header>

            <form wire:submit="saveRecipient" class="apple-operations-form apple-operations-form--recipients">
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
                <table class="apple-data-table">
                    <thead><tr><th>Name</th><th>Minimum Severity</th><th>Mode</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse($recipients as $recipient)
                            <tr>
                                <td><b>{{ $recipient->display_name }}</b></td><td>{{ $recipient->minimum_severity }}</td><td>{{ $recipient->receive_escalations_only ? 'Escalations' : 'All matching alerts' }}</td><td>{{ $recipient->is_active ? 'Active' : 'Inactive' }}</td>
                                <td><button wire:click="editRecipient({{ $recipient->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteRecipient({{ $recipient->id }})" wire:confirm="Delete this recipient?"><i data-lucide="trash-2"></i></button></td>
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

            <form wire:submit="saveScheduledReport" class="apple-operations-form apple-operations-form--scheduled-reports">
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
                    <select wire:model="reportFormat"><option value="pdf">PDF</option><option value="excel">Excel / CSV</option></select>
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
                                <td><b>{{ $report->name }}</b></td><td>{{ ucfirst($report->frequency) }}</td><td>{{ strtoupper($report->format) }}</td><td>{{ $report->recipient_email }}</td><td>{{ $report->runs->first()?->status ?? 'Not run' }}</td>
                                <td><button wire:click="editScheduledReport({{ $report->id }})"><i data-lucide="pencil"></i></button><button class="apple-delete-button" wire:click="deleteScheduledReport({{ $report->id }})" wire:confirm="Delete this schedule?"><i data-lucide="trash-2"></i></button></td>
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
