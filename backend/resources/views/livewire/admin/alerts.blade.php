<div class="apple-alert-workspace">
    <header class="apple-page-header"><div><h1>Alerts Management</h1><p>Real-time monitoring and incident response.</p></div></header>
    <div class="apple-alert-filters"><label>Status<select wire:model.live="status"><option>All</option><option>New</option><option>Acknowledged</option><option>Resolved</option></select></label><label>Severity<select wire:model.live="severity"><option>All</option><option>Critical</option><option>High</option><option>Warning</option><option>Low</option></select></label><label>Sensor node<select wire:model.live="nodeId"><option value="">All nodes</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach</select></label></div>
    <div class="apple-alert-layout">
        <section class="apple-alert-cards">
            @forelse($alerts as $alert)
                @php($severity = strtolower($alert->severity_level))
                <button wire:key="alert-{{ $alert->id }}" wire:click="selectAlert({{ $alert->id }})" class="apple-alert-card apple-alert-card--compact {{ $selectedAlert?->id === $alert->id ? 'is-selected' : '' }} {{ in_array($severity, ['critical', 'high']) ? 'is-critical' : 'is-medium' }}">
                    <span class="apple-alert-card-icon"><i data-lucide="{{ in_array($severity, ['critical', 'high']) ? 'triangle-alert' : 'activity' }}"></i></span><span class="apple-alert-card-content"><span><strong>{{ $alert->alert_type }}</strong><b>{{ ucfirst($alert->severity_level) }}</b><small>{{ $alert->triggered_at->isFuture() ? $alert->triggered_at->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></span><p>{{ $alert->sensorNode?->location ?? 'Unknown location' }} safety threshold has been exceeded.</p><em><i data-lucide="radio-tower"></i>{{ $alert->sensorNode?->node_code ?? '--' }} <i data-lucide="map-pin"></i>{{ $alert->sensorNode?->location ?? '--' }}</em></span><i class="apple-alert-chevron" data-lucide="chevron-right"></i>
                </button>
            @empty <p class="apple-empty-state">No alerts match the selected filter.</p>@endforelse
        </section>
        <aside class="apple-alert-detail">
            @if($selectedAlert)
                @php($selectedSeverity = strtolower($selectedAlert->severity_level))
                <header><span class="apple-severity {{ in_array($selectedSeverity, ['critical', 'high']) ? 'is-critical' : '' }}">{{ ucfirst($selectedAlert->severity_level) }}</span><span>ID: AL-{{ str_pad((string) $selectedAlert->id, 4, '0', STR_PAD_LEFT) }}</span></header>
                <h2>{{ $selectedAlert->alert_type }}</h2><p>{{ $selectedAlert->sensorNode?->location ?? 'Unknown location' }} requires safety review because an alert was recorded for this sensor node.</p>
                <section><h3><i data-lucide="activity"></i>Trigger Reading</h3><div class="apple-telemetry"><strong>{{ $selectedAlert->triggerReading?->temperature ?? '--' }}<small>C temperature</small></strong><span>{{ $selectedAlert->sensorNode?->node_code ?? '--' }}<br>Recorded: {{ $selectedAlert->triggerReading?->recorded_at?->format('d M, H:i') ?? 'No reading available' }}</span></div></section>
                <section><h3><i data-lucide="package"></i>Assets at Time of Alert</h3>@forelse($selectedAlert->assetSnapshots as $asset)<p>{{ $asset->asset_name }} <small>{{ $asset->location }}</small></p>@empty<p class="apple-empty-state">No asset snapshots were recorded for this alert.</p>@endforelse</section>
                <footer class="apple-alert-actions">
                    @php($replayArea = $selectedAlert->sensorNode?->area)
                    @if($replayArea && (auth()->user()?->hasPermission('settings.manage') || $replayArea->floorPlans->contains('status', 'Published')))
                        <a class="apple-secondary-link" href="{{ route('admin.areas.twin', $replayArea).'?presentation=1&replay='.$selectedAlert->id }}"><i data-lucide="history"></i>Replay incident</a>
                    @endif
                    @if($successMessage)<p class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</p>@endif
                    @if($selectedAlert->alert_status === 'New')
                        <label><span>Incident remarks</span><textarea wire:model="incidentRemarks" rows="3" placeholder="Record what you observed before acknowledging"></textarea>@error('incidentRemarks')<small>{{ $message }}</small>@enderror</label>
                        <button class="apple-primary-button" type="button" wire:click="acknowledge({{ $selectedAlert->id }})" wire:loading.attr="disabled" wire:target="acknowledge"><i data-lucide="badge-check"></i><span wire:loading.remove wire:target="acknowledge">Acknowledge Alert</span><span wire:loading wire:target="acknowledge">Saving...</span></button>
                    @elseif($selectedAlert->alert_status === 'Acknowledged')
                        <label><span>Incident remarks</span><textarea wire:model="incidentRemarks" rows="3" placeholder="Add or update the inspection notes"></textarea>@error('incidentRemarks')<small>{{ $message }}</small>@enderror</label>
                        <div class="apple-alert-action-row"><button class="apple-filter-button" type="button" wire:click="updateRemarks({{ $selectedAlert->id }})" wire:loading.attr="disabled" wire:target="updateRemarks"><i data-lucide="save"></i>Save Remarks</button><button class="apple-filter-button" type="button" wire:click="resolve({{ $selectedAlert->id }}, 'False Alarm')" wire:confirm="Mark this alert as a false alarm?">False Alarm</button><button class="apple-primary-button" type="button" wire:click="resolve({{ $selectedAlert->id }}, 'Resolved')" wire:confirm="Confirm this incident is resolved?"><i data-lucide="circle-check-big"></i>Resolve</button></div>
                    @else
                        <span class="apple-table-status is-ok">{{ $selectedAlert->alert_status }}{{ $selectedAlert->resolver ? ' by '.$selectedAlert->resolver->full_name : '' }}</span>
                    @endif
                    @if(auth()->user()?->hasPermission('asset.manage'))<a wire:navigate class="apple-secondary-link" href="{{ route('admin.assets') }}"><i data-lucide="package-search"></i>Open Asset Inventory</a>@endif
                </footer>
            @else <p class="apple-empty-state">Select an alert to inspect its details.</p>@endif
        </aside>
    </div>
</div>
