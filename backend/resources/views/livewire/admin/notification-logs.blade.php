<div class="apple-directory-page">
    @if($page)
        @php($pageInfo = \App\Livewire\Admin\NotificationLogs::PAGES[$page])
        <header class="apple-page-header"><div><h1>{{ $pageInfo['title'] }}</h1><p>{{ $pageInfo['subtitle'] }}</p></div></header>
        @if($pageInfo['item'])<x-admin.section-tabs :label="$pageInfo['item'].' sections'" :tabs="\App\Support\AdminNavigation::subTabs($pageInfo['item'], auth()->user(), request())" />@endif
    @else
    <header class="apple-page-header">
        <div>
            <h1>{{ match($logView) { 'audit' => 'Audit Logs', 'sensor-health' => 'Sensor Health Logs', default => 'Notification Logs' } }}</h1>
            <p>{{ match($logView) { 'audit' => 'Trace management and system actions for accountability.', 'sensor-health' => 'Review second-level node status changes and the evidence recorded before a failure.', default => 'Real-time status of all dispatched alerts via Telegram.' } }}</p>
        </div>
    </header>


    <div class="apple-log-tabs" role="tablist" aria-label="Log type">
        <button type="button" wire:click="$set('logView', 'notifications')" class="{{ $logView === 'notifications' ? 'is-active' : '' }}">Notification Logs</button>
        <button type="button" wire:click="$set('logView', 'audit')" class="{{ $logView === 'audit' ? 'is-active' : '' }}">Audit Logs</button>
        <button type="button" wire:click="$set('logView', 'sensor-health')" class="{{ $logView === 'sensor-health' ? 'is-active' : '' }}">Sensor Health</button>
    </div>
    @endif

    @if($logView === 'notifications')
        <div class="apple-table-controls apple-log-controls admin-toolbar">
            <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search recipient or chat ID..."></label>
            <select wire:model.live="status" class="apple-filter-button" aria-label="Notification status"><option value="All">All statuses</option><option value="pending">Pending</option><option value="sent">Sent</option><option value="failed">Failed</option></select>
        </div>
        @error('retry')<p class="apple-inline-message" role="alert">{{ $message }}</p>@enderror
        <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Notification ID</th><th>Alert ID</th><th>Recipient</th><th>Channel</th><th>Status</th><th>Attempts</th><th>Timestamp</th><th>Actions</th></tr></thead><tbody>@forelse($logs as $log)<tr><td data-label="Notification ID">LOG-{{ str_pad((string) $log->id, 4, '0', STR_PAD_LEFT) }}</td><td data-label="Alert ID"><b>ALT-{{ str_pad((string) $log->alert_id, 4, '0', STR_PAD_LEFT) }}</b></td><td data-label="Recipient">{{ $log->user?->full_name ?? 'Unassigned' }}</td><td data-label="Channel"><span class="apple-channel"><i data-lucide="send"></i>Telegram</span></td><td data-label="Status"><span title="{{ $log->last_error }}" class="apple-table-status {{ strtolower($log->message_status) === 'sent' ? 'is-ok' : 'is-risk' }}">{{ ucfirst($log->message_status) }}</span></td><td data-label="Attempts">{{ $log->attempt_count }}</td><td data-label="Timestamp">{{ $log->sent_at?->local()->format('d M Y, H:i:s') ?? '--' }}</td><td data-label="Actions">@if($log->message_status === 'failed')<button class="apple-filter-button" wire:click="retry({{ $log->id }})">Resend</button>@else<span>--</span>@endif</td></tr>@empty<tr><td colspan="8" class="apple-empty-state">No notification logs found.</td></tr>@endforelse</tbody></table></div><footer>Showing {{ $logs->count() }} notification log(s)</footer></section>
    @elseif($logView === 'audit')
        <div class="apple-table-controls apple-log-controls admin-toolbar">
            <select wire:model.live="auditAction" class="apple-filter-button" aria-label="Audit action"><option value="All">All actions</option>@foreach($auditActions as $action)<option value="{{ $action }}">{{ str_replace('_', ' ', $action) }}</option>@endforeach</select>
            <select wire:model.live="auditSubject" class="apple-filter-button" aria-label="Audit subject"><option value="All">All records</option>@foreach($auditSubjects as $subject)<option value="{{ $subject }}">{{ class_basename($subject) }}</option>@endforeach</select>
            <label class="admin-date-field">Start date<input wire:model="auditStartDate" class="apple-filter-button" type="date" aria-label="Audit start date">@error('auditStartDate')<small>{{ $message }}</small>@enderror</label>
            <label class="admin-date-field">End date<input wire:model="auditEndDate" class="apple-filter-button" type="date" aria-label="Audit end date">@error('auditEndDate')<small>{{ $message }}</small>@enderror</label>
            <button class="apple-filter-button" type="button" wire:click="applyAuditFilters"><i data-lucide="filter"></i>Apply</button>
            <button class="apple-filter-button" type="button" wire:click="resetAuditFilters"><i data-lucide="rotate-ccw"></i>Reset</button>
            <a class="apple-primary-button" data-help="activity-export" href="{{ route('admin.audit.export.csv', array_filter(['action' => $auditAction !== 'All' ? $auditAction : null, 'subject_type' => $auditSubject !== 'All' ? $auditSubject : null, 'start_date' => $appliedAuditStartDate ?: null, 'end_date' => $appliedAuditEndDate ?: null])) }}"><i data-lucide="download"></i>Export CSV</a>
        </div>
        <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table apple-audit-table"><thead><tr><th>Action</th><th>Performed By</th><th>Record</th><th>Details</th><th>IP Address</th><th>Timestamp</th></tr></thead><tbody>@forelse($activityLogs as $activity)<tr><td data-label="Action"><b>{{ str_replace(['.', '_'], [' / ', ' '], $activity->action) }}</b></td><td data-label="Performed By">{{ $activity->user?->full_name ?? ($activity->action === 'auth.login_failed' ? 'Not signed in' : 'System device') }}</td><td data-label="Record">{{ class_basename($activity->subject_type) }} #{{ $activity->subject_id }}</td><td data-label="Details">{{ $activity->metadata ? json_encode($activity->metadata, JSON_UNESCAPED_SLASHES) : '--' }}</td><td data-label="IP Address">{{ $activity->ip_address ?? '--' }}</td><td data-label="Timestamp">{{ $activity->created_at->local()->format('d M Y, H:i:s') }}</td></tr>@empty<tr><td colspan="6" class="apple-empty-state">No audit activity recorded for these filters.</td></tr>@endforelse</tbody></table></div><footer>Showing up to 100 recent audit record(s)</footer></section>
    @else
        <div class="apple-table-controls apple-log-controls admin-toolbar">
            <select wire:model.live="healthNodeId" class="apple-filter-button" aria-label="Sensor node"><option value="All">All sensor nodes</option>@foreach($healthNodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach</select>
            @if(auth()->user()->hasPermission('report.export'))<a class="apple-primary-button" href="{{ route('admin.sensor-health.export.csv', ['node_id' => $healthNodeId !== 'All' ? $healthNodeId : null]) }}"><i data-lucide="download"></i>Export CSV</a>@endif
        </div>
        <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Node</th><th>Location</th><th>Previous</th><th>Current</th><th>Reason</th><th>Evidence</th><th>Observed At</th></tr></thead><tbody>@forelse($healthEvents as $event)<tr><td data-label="Node"><b>{{ $event->node?->node_code ?? 'Deleted node' }}</b></td><td data-label="Location">{{ $event->node?->location ?? '--' }}</td><td data-label="Previous">{{ $event->from_status ?? '--' }}</td><td data-label="Current"><span class="apple-table-status {{ $event->to_status === 'Online' ? 'is-ok' : 'is-risk' }}">{{ $event->to_status }}</span></td><td data-label="Reason">{{ $event->reason }}</td><td data-label="Evidence">{{ $event->context ? json_encode($event->context, JSON_UNESCAPED_SLASHES) : '--' }}</td><td data-label="Observed At">{{ $event->observed_at->local()->format('d M Y, H:i:s') }}</td></tr>@empty<tr><td colspan="7" class="apple-empty-state">No sensor health events recorded.</td></tr>@endforelse</tbody></table></div><footer>Showing up to 200 recent sensor health event(s)</footer></section>
    @endif
</div>
