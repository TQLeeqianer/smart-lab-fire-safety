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

                @php
                    $exitZone = $guidance ? $plan->zones->firstWhere('id', $guidance['exit_zone_id'] ?? null) : null;
                    $showDanger = ! $isDeviceAlert && in_array($commandState, ['critical', 'response', 'resolved'], true);
                    $zoneCentre = fn ($zone) => ['x' => collect($zone->polygon)->avg(fn ($point) => $point[0]) * 100, 'y' => collect($zone->polygon)->avg(fn ($point) => $point[1]) * 100];
                    // The room crop can cut off the exit; widen it so the way out stays on screen.
                    if ($viewport && $exitZone) {
                        $exitPoints = collect($exitZone->polygon);
                        $left = max(0, min($viewport['x'], $exitPoints->min(0) - 0.02));
                        $top = max(0, min($viewport['y'], $exitPoints->min(1) - 0.02));
                        $right = min(1, max($viewport['x'] + $viewport['w'], $exitPoints->max(0) + 0.02));
                        $bottom = min(1, max($viewport['y'] + $viewport['h'], $exitPoints->max(1) + 0.02));
                        $viewport = ['x' => $left, 'y' => $top, 'w' => $right - $left, 'h' => $bottom - $top];
                    }
                @endphp
                <div class="cc-floor-shell cc-floor-flat">
                    <div class="cc-plan-frame {{ $viewport ? 'is-cropped' : '' }}" style="--plan-aspect: {{ ($plan->imageAspectRatio() ?? 1.6) * ($viewport ? $viewport['w'] / $viewport['h'] : 1) }}">
                        <div class="cc-plan-canvas" @if($viewport) style="left:{{ -$viewport['x'] / $viewport['w'] * 100 }}%;top:{{ -$viewport['y'] / $viewport['h'] * 100 }}%;width:{{ 100 / $viewport['w'] }}%;height:{{ 100 / $viewport['h'] }}%" @endif>
                            @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} zone map">
                                @foreach($plan->zones as $zone)
                                    @php($activeZone = $zone->id === $incidentZoneId)
                                    <polygon tabindex="0" class="cc-zone {{ $activeZone ? 'is-active' : '' }} {{ $exitZone && $zone->id === $exitZone->id ? 'is-exit' : '' }}" aria-label="{{ $zone->name }}{{ $activeZone ? ' - '.$stateLabel : '' }}" points="{{ collect($zone->polygon)->map(fn($point) => ($point[0] * 100).','.($point[1] * 100))->implode(' ') }}" />
                                @endforeach
                                @if($guidance)
                                    <line class="cc-route" x1="{{ $guidance['from']['x'] * 100 }}" y1="{{ $guidance['from']['y'] * 100 }}" x2="{{ $guidance['to']['x'] * 100 }}" y2="{{ $guidance['to']['y'] * 100 }}" />
                                @endif
                            </svg>

                            @if($incidentZone && $commandState !== 'normal')
                                @php($c = ['x' => $zoneCentre($incidentZone)['x'], 'y' => collect($incidentZone->polygon)->min(1) * 100])
                                <span class="cc-zone-tag is-danger" style="left:{{ $c['x'] }}%;top:{{ $c['y'] }}%">{{ $isDeviceAlert ? 'Sensor offline' : ($commandState === 'warning' ? 'Warning' : 'Danger') }}: {{ $incidentZone->name }}</span>
                            @endif
                            @if($exitZone)
                                @php($c = $zoneCentre($exitZone))
                                <span class="cc-zone-tag is-exit" style="left:{{ $c['x'] }}%;top:{{ $c['y'] }}%"><i data-lucide="door-open"></i>Way out: {{ $exitZone->name }}</span>
                            @endif

                            @if($showDanger && $presentationNode?->map_x !== null)
                                <div class="cc-risk-field" style="left:{{ $presentationNode->map_x * 100 }}%;top:{{ $presentationNode->map_y * 100 }}%" aria-hidden="true"></div>
                            @endif
                            @foreach($nodes->whereNotNull('map_x') as $node)
                                <button type="button" wire:click="selectEntity('sensor', {{ $node->id }})" class="cc-marker cc-sensor-marker {{ $node->id === $presentationNode?->id ? 'is-primary' : '' }}" style="left:{{ $node->map_x * 100 }}%;top:{{ $node->map_y * 100 }}%" aria-label="Sensor {{ $node->node_code }}, {{ $node->health_status }}"><i data-lucide="radio-tower"></i><span>{{ $node->node_code }}</span></button>
                            @endforeach
                            @foreach($assets->whereNotNull('map_x') as $asset)
                                @php($atRisk = $presentationAffected->contains(fn($item) => (int) ($item->asset_id ?? $item->id) === $asset->id))
                                <button type="button" wire:click="selectEntity('asset', {{ $asset->id }})" class="cc-marker cc-asset-marker {{ $atRisk ? 'is-affected' : '' }}" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" aria-label="Asset {{ $asset->asset_name }}{{ $atRisk ? ', at risk' : '' }}"><i data-lucide="package"></i><span>{{ $asset->asset_name }}</span></button>
                            @endforeach
                        </div>
                    </div>
                </div>

                <dl class="cc-map-key" aria-label="What the map shows">
                    @if($commandState === 'normal')
                        <div class="is-ok"><dt>Room</dt><dd>No open alert</dd></div>
                    @elseif($isDeviceAlert)
                        <div class="is-warn"><dt>Problem</dt><dd>{{ $presentationNode?->node_code ?? 'A sensor' }} stopped reporting</dd></div>
                    @else
                        <div class="is-danger"><dt>{{ $commandState === 'warning' ? 'Warning in' : 'Danger in' }}</dt><dd>{{ $incidentZone?->name ?? 'Area not marked on the map' }}</dd></div>
                    @endif
                    @if(! $isDeviceAlert && $commandState !== 'normal')
                        <div class="{{ $presentationAffected->isNotEmpty() ? 'is-warn' : '' }}"><dt>Equipment at risk</dt><dd>{{ $presentationAffected->count() }} {{ str('item')->plural($presentationAffected->count()) }}@if($presentationAffected->isNotEmpty()), RM {{ number_format((float) $presentationAffected->sum('estimated_value')) }}@endif</dd></div>
                    @endif
                    @if($presentationAlert && ! $isDeviceAlert)
                        <div class="{{ $exitZone ? 'is-ok' : 'is-warn' }}"><dt>Way out</dt><dd>{{ $exitZone?->name ?? (($presentation['exit_guidance_status'] ?? '') === 'no_incident_zone' ? 'Alert area not marked on the map' : 'No way out marked on the map') }}</dd></div>
                    @endif
                    <div><dt>On the map</dt><dd>{{ $nodes->whereNotNull('map_x')->count() }} {{ str('sensor')->plural($nodes->whereNotNull('map_x')->count()) }}, {{ $assets->whereNotNull('map_x')->count() }} equipment</dd></div>
                </dl>
            </section>

            <aside class="cc-rail" aria-label="Alert details">
                <div class="cc-rail-state">
                    <span class="cc-state-dot" aria-hidden="true"></span>
                    <div><small>Room status</small><h2>{{ $stateLabel }}</h2></div>
                    @if(($presentation['source'] ?? null) === 'simulation')<strong>PRACTICE</strong>@endif
                </div>

                @if($selected ?? null)
                    <section class="cc-normal-summary cc-selected" data-twin-selected>
                        <div class="cc-selected-head"><small>{{ $selectedKind === 'asset' ? 'Equipment' : 'Sensor' }}</small><button type="button" wire:click="selectEntity('', 0)" aria-label="Close details"><i data-lucide="x"></i></button></div>
                        <h3>{{ $selectedKind === 'asset' ? $selected->asset_name : $selected->node_code }}</h3>
                        <p>{{ $selected->floorPlanZone?->name ?? $area->name }}</p>
                        @if($selectedKind === 'sensor')
                            <dl><dt>Status</dt><dd>{{ $selected->health_status ?? $selected->node_status }}</dd><dt>Temperature</dt><dd>{{ $selected->latestReading ? $selected->latestReading->temperature.' °C' : 'No recent data' }}</dd><dt>Smoke</dt><dd>{{ $selected->latestReading?->smoke_level ?? 'No recent data' }}</dd></dl>
                        @else
                            <dl><dt>Type</dt><dd>{{ $selected->assetType?->name ?? $selected->asset_type }}</dd><dt>Status</dt><dd>{{ $selected->asset_status }}</dd><dt>Value</dt><dd>RM {{ number_format((float) $selected->estimated_value, 2) }}</dd></dl>
                        @endif
                    </section>
                @endif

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
                        @if(config('app.show_replay_links'))<a href="{{ route('admin.areas.twin', $area).'?presentation=1&replay='.$presentationAlert->id }}"><i data-lucide="history"></i>Replay alert</a>@endif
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
