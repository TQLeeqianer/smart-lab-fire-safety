@php
    $commandState = $presentation['state'] ?? 'normal';
    $isDeviceAlert = ($presentation['alert_kind'] ?? 'hazard') === 'device';
    $stateLabel = $isDeviceAlert && in_array($commandState, ['critical', 'response'], true) ? 'Sensor offline' : match($commandState) {
        'warning' => 'Warning',
        'critical' => 'Critical',
        'response' => 'Someone responding',
        'resolved' => 'Resolved',
        default => 'Normal',
    };
    $incidentZoneId = $presentation['incident_zone_id'] ?? null;
    $incidentZone = $plan?->zones->firstWhere('id', $incidentZoneId);
    $guidance = $presentation['exit_guidance'] ?? null;
    $latestAck = $presentationAlert?->acknowledgements?->sortByDesc('acknowledged_at')->first();
@endphp

<div class="cc-root" data-command-centre data-command-state="{{ $commandState }}" data-incident-id="{{ $presentation['incident_id'] ?? '' }}" wire:poll.5s>
    <div class="cc-offline-copy" data-command-offline hidden role="status"><i data-lucide="wifi-off"></i><strong>Offline: showing the last copy</strong><span>You can still read it. Buttons work again once you are back online.</span></div>
    <header class="cc-topbar">
        <div class="cc-brand">
            <span class="cc-brand-mark" aria-hidden="true">S</span>
            <span><strong>SafeLab Sentinel</strong><small>{{ $area->name }} live view</small></span>
        </div>
        @if($drillPresentation)
            <div class="cc-drill-identity" data-drill-identity>
                <span>{{ $drillPresentation['kind_label'] }}</span>
                <span>{{ $drillPresentation['source_label'] }}</span>
                <strong>{{ $drillPresentation['reference'] }}</strong>
                <em>{{ $drillPresentation['alert_reference'] ?? 'Alert pending' }}</em>
            </div>
        @else
            <div class="cc-live-clock" aria-label="Current operational time">
                <strong data-command-clock>{{ now(config('app.operational_timezone'))->format('H:i:s') }}</strong>
                <span><i data-lucide="radio"></i> Live</span>
            </div>
        @endif
        <div class="cc-topbar-actions">
            <label class="cc-area-select"><span>Room</span><select onchange="window.location.href=this.value">@foreach($allAreas as $option)<option value="{{ route('admin.areas.twin', $option).'?presentation=1' }}" @selected($option->is($area))>{{ $option->name }}</option>@endforeach</select></label>
            <button type="button" data-command-fullscreen aria-label="Open fullscreen" title="Open fullscreen"><i data-lucide="maximize-2"></i></button>
            <a href="{{ route('admin.areas.twin', $area) }}" aria-label="Exit presentation" title="Exit presentation"><i data-lucide="x"></i><span>Exit</span></a>
        </div>
    </header>

    @if(!$plan)
        <section class="cc-empty"><i data-lucide="map"></i><h1>No room map yet</h1><p>Publish a floor plan for {{ $area->name }} first, then open this view.</p></section>
    @else
        <div class="cc-workspace">
            <section class="cc-stage" data-command-stage aria-label="{{ $area->name }} live digital twin">
                <div class="cc-scan-line" aria-hidden="true"></div>
                <header class="cc-stage-heading">
                    <p>{{ $area->code }} / {{ $plan->name }}</p>
                    <h1>Live room map</h1>
                    <span>{{ $area->buildingName() ?: 'Building not set' }}{{ $area->floor ? ' / '.$area->floor : '' }} &bull; Last update {{ $presentation['updated_at'] ? \Illuminate\Support\Carbon::parse($presentation['updated_at'])->timezone(config('app.operational_timezone'))->format('H:i:s') : 'not available' }}</span>
                </header>

                <div class="cc-floor-shell">
                    @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} zone map">
                        @foreach($plan->zones as $zone)
                            @php($activeZone = $zone->id === $incidentZoneId)
                            <polygon tabindex="0" class="cc-zone {{ $activeZone ? 'is-active' : '' }}" aria-label="{{ $zone->name }}{{ $activeZone ? ' - '.$stateLabel : '' }}" points="{{ collect($zone->polygon)->map(fn($point) => ($point[0] * 100).','.($point[1] * 100))->implode(' ') }}" />
                            <text class="cc-zone-label" x="{{ collect($zone->polygon)->avg(fn($point) => $point[0]) * 100 }}" y="{{ collect($zone->polygon)->avg(fn($point) => $point[1]) * 100 }}">{{ $zone->name }}</text>
                        @endforeach
                        @if($guidance)
                            <line class="cc-route" x1="{{ $guidance['from']['x'] * 100 }}" y1="{{ $guidance['from']['y'] * 100 }}" x2="{{ $guidance['to']['x'] * 100 }}" y2="{{ $guidance['to']['y'] * 100 }}" />
                        @endif
                    </svg>

                    @foreach($nodes->whereNotNull('map_x') as $node)
                        <button type="button" wire:click="selectEntity('sensor', {{ $node->id }})" class="cc-marker cc-sensor-marker {{ $node->id === $presentationNode?->id ? 'is-primary' : '' }}" style="left:{{ $node->map_x * 100 }}%;top:{{ $node->map_y * 100 }}%" aria-label="Sensor {{ $node->node_code }}, {{ $node->health_status }}"><i data-lucide="radio-tower"></i><span>{{ $node->node_code }}</span></button>
                    @endforeach
                    @foreach($assets->whereNotNull('map_x') as $asset)
                        <button type="button" wire:click="selectEntity('asset', {{ $asset->id }})" class="cc-marker cc-asset-marker {{ $presentationAffected->contains(fn($item) => (int) ($item->asset_id ?? $item->id) === $asset->id) ? 'is-affected' : '' }}" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" aria-label="Asset {{ $asset->asset_name }}"><i data-lucide="package"></i><span>{{ $asset->asset_name }}</span></button>
                    @endforeach

                    @if(! $isDeviceAlert && in_array($commandState, ['critical', 'response', 'resolved'], true) && $presentationNode?->map_x !== null)
                        <div class="cc-risk-field" style="left:{{ $presentationNode->map_x * 100 }}%;top:{{ $presentationNode->map_y * 100 }}%" aria-hidden="true"></div>
                        <span class="cc-risk-caption" style="left:{{ $presentationNode->map_x * 100 }}%;top:{{ min(94, ($presentationNode->map_y * 100) + 14) }}%">Danger area</span>
                    @endif

                    @if($guidance)
                        <span class="cc-route-caption">Way out</span>
                    @elseif($presentationAlert && ($presentation['exit_guidance_status'] ?? '') === 'not_configured')
                        <span class="cc-route-caption is-missing">No way out marked on the map</span>
                    @elseif($presentationAlert && ($presentation['exit_guidance_status'] ?? '') === 'no_incident_zone')
                        <span class="cc-route-caption is-missing">Alert area not marked on the map</span>
                    @endif
                </div>
            </section>

            <aside class="cc-rail" aria-label="Alert details">
                <div class="cc-rail-state">
                    <span class="cc-state-dot" aria-hidden="true"></span>
                    <div><small>Room status</small><h2>{{ $stateLabel }}</h2></div>
                    @if(($presentation['source'] ?? null) === 'simulation')<strong>PRACTICE</strong>@endif
                </div>

                @if($drillPresentation)
                    @include('livewire.admin.partials.safety-drill-mission-rail')
                @endif

                @if($presentationAlert)
                    <section class="cc-incident-summary">
                        <div><span>Alert #{{ $presentationAlert->id }}</span><strong>{{ $presentationAlert->severity_level }}</strong></div>
                        <h3>{{ $presentationAlert->alert_type }}</h3>
                        <dl>
                            <dt>Part of room</dt><dd>{{ $incidentZone?->name ?? 'Not configured' }}</dd>
                            <dt>Sensor</dt><dd>{{ $presentationAlert->sensorNode?->node_code ?? 'Unknown' }}</dd>
                            <dt>From</dt><dd>{{ ($presentation['source'] ?? 'physical') === 'simulation' ? 'Practice' : 'Real sensor' }}</dd>
                            <dt>Started</dt><dd>{{ $presentationAlert->triggered_at?->timezone(config('app.operational_timezone'))->format('H:i:s') }}</dd>
                            <dt>Time since alert</dt><dd class="cc-timer" data-triggered-at="{{ $presentationAlert->triggered_at?->toIso8601String() }}">00:00</dd>
                        </dl>
                    </section>

                    <section class="cc-evidence">
                        <h3>Why it went off</h3>
                        @forelse($presentation['evidence'] as $item)
                            <div><i data-lucide="triangle-alert"></i><span>{{ $item['message'] }}</span></div>
                        @empty
                            <p>The reading that set it off was not saved.</p>
                        @endforelse
                    </section>

                    <section class="cc-assets">
                        <div><h3>Equipment at risk</h3><span>{{ $presentationAffected->count() }}</span></div>
                        <p>{{ $presentationAffectedSource }}</p>
                        @forelse($presentationAffected as $item)
                            <button type="button" @if(isset($item->id)) wire:click="selectEntity('asset', {{ $item->id }})" @endif><span>{{ $item->asset_name }}</span><strong>RM {{ number_format((float) $item->estimated_value, 2) }}</strong></button>
                        @empty
                            <small>No equipment list was saved for this alert.</small>
                        @endforelse
                        <footer><span>Total value</span><strong>RM {{ number_format((float) $presentationAffected->sum('estimated_value'), 2) }}</strong></footer>
                    </section>

                    <div class="cc-response-command">
                        <a href="{{ route('admin.areas.twin', $area).'?presentation=1&replay='.$presentationAlert->id }}"><i data-lucide="history"></i>Replay alert</a>
                        @if($canAcknowledge && $presentationAlert->alert_status === 'New')
                            <button type="button" data-online-mutation wire:click="acknowledgeIncident({{ $presentationAlert->id }})" wire:loading.attr="disabled" wire:target="acknowledgeIncident"><i data-lucide="siren"></i>I'm responding</button>
                        @elseif($presentationAlert->alert_status === 'Acknowledged')
                            <a href="{{ route('admin.alerts') }}"><i data-lucide="timer"></i>Open the alert</a>
                            @if($latestAck)<small>{{ $latestAck->user?->full_name ?? 'Duty staff' }} is responding</small>@endif
                        @elseif($presentationAlert->alert_status === 'Resolved')
                            <a href="{{ route('admin.alerts') }}"><i data-lucide="circle-check-big"></i>See how it ended</a>
                        @else
                            <a href="{{ route('admin.alerts') }}">Open the alert</a>
                        @endif
                    </div>
                @elseif($commandState === 'warning')
                    <section class="cc-warning-summary"><i data-lucide="thermometer"></i><h3>Close to the alarm level</h3><p>{{ $presentation['evidence'][0]['message'] ?? 'A reading is close to its alarm level.' }}</p><small>No alert has been created.</small></section>
                @else
                    <section class="cc-normal-summary"><i data-lucide="shield-check"></i><h3>All normal</h3><p>No open alerts.</p><dl><dt>Sensors online</dt><dd>{{ $nodes->where('health_status', 'Online')->count() }}</dd><dt>Equipment</dt><dd>{{ $assets->count() }}</dd><dt>Areas watched</dt><dd>{{ $plan->zones->count() }}</dd></dl></section>
                @endif
            </aside>
        </div>

        @if($drillPresentation)
        <footer class="cc-sensor-strip cc-drill-strip" data-drill-status-strip>
            <div><i data-lucide="milestone"></i><span>Stage</span><strong>{{ $drillPresentation['stage'] }}</strong></div>
            <div><i data-lucide="timer"></i><span>Elapsed</span><strong>{{ $drillPresentation['elapsed_label'] }}</strong></div>
            <div><i data-lucide="list-checks"></i><span>Required tasks</span><strong>{{ $drillPresentation['progress']['terminal'] }} / {{ $drillPresentation['progress']['required'] }}</strong></div>
            <div><i data-lucide="circle-dashed"></i><span>Unresolved</span><strong>{{ $drillPresentation['unresolved_count'] }}</strong></div>
            <div><i data-lucide="send"></i><span>Delivery</span><strong>Delivery {{ strtolower($drillPresentation['delivery']['status']) }}</strong></div>
            <div><i data-lucide="users"></i><span>Responders</span><strong>{{ $drillPresentation['responders'] ? implode(', ', $drillPresentation['responders']) : 'Unassigned' }}</strong></div>
        </footer>
        @else
        <footer class="cc-sensor-strip">
            <div><span>Node</span><strong>{{ $presentationNode?->node_code ?? 'No node' }}</strong></div>
            <div><i data-lucide="thermometer"></i><span>Temperature</span><strong>{{ $presentationReading ? number_format((float) $presentationReading->temperature, 1).' C' : 'No data' }}</strong></div>
            <div><i data-lucide="activity"></i><span>Smoke</span><strong>{{ $presentationReading?->smoke_level ?? 'No data' }}</strong></div>
            <div><i data-lucide="flame"></i><span>Flame</span><strong>{{ $presentationReading ? ($presentationReading->flame_detected ? 'Detected' : 'Not detected') : 'No data' }}</strong></div>
            <div><i data-lucide="signal"></i><span>Network</span><strong>{{ $presentationNode?->health_status ?? 'No Data' }}</strong></div>
            <div><i data-lucide="plug-zap"></i><span>Physical Link</span><span class="cc-visually-hidden">Physical Link Preview</span><strong>Preview</strong></div>
        </footer>
        @endif
    @endif
</div>
