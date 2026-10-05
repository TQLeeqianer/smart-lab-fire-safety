@php
    $replayAlert = $replay['alert'];
    $replayEvents = collect($replay['events']);
    $firstEvent = $replayEvents->first();
    $firstSample = collect($replay['samples'])->first();
    $incidentZoneId = $replayAlert['zone_id'];
    $incidentNode = $nodes->firstWhere('id', $replayAlert['node_id']);
    $affectedAssets = collect($replay['affected_assets']['items']);
    $startsAt = \Illuminate\Support\Carbon::parse($replay['window']['starts_at']);
    $endsAt = \Illuminate\Support\Carbon::parse($replay['window']['ends_at']);
    $duration = max(0, $startsAt->diffInSeconds($endsAt));
    $payload = e(json_encode($replay, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_HEX_TAG));
    $replayDrill = $replay['drill'] ?? null;
@endphp

<div class="cc-root cc-replay-root"
     data-command-centre
     data-replay-root
     tabindex="0"
     data-command-state="normal"
     data-replay-payload="{!! $payload !!}">
    <header class="cc-topbar">
        <div class="cc-brand">
            <span class="cc-brand-mark" aria-hidden="true">S</span>
            <span><strong>SafeLab Sentinel</strong><small>{{ $area->name }} incident replay</small></span>
        </div>
        <div class="cc-replay-status" aria-label="Replay status">
            <span>REPLAY</span>
            <strong>{{ $replayAlert['reference'] }}</strong>
            @if($replayAlert['source'] === 'simulation')<em>SIMULATION</em>@endif
            <em data-replay-offline hidden>OFFLINE REPLAY COPY</em>
        </div>
        <div class="cc-topbar-actions">
            <span class="cc-replay-clock"><strong data-replay-current-time>00:00</strong><small>/ {{ gmdate('i:s', $duration) }}</small></span>
            <button type="button" data-command-fullscreen aria-label="Open fullscreen" title="Open fullscreen"><i data-lucide="maximize-2"></i></button>
            <a href="{{ route('admin.areas.twin', $area).'?presentation=1' }}" aria-label="Return to live" title="Return to live"><i data-lucide="radio"></i><span>Live</span></a>
            <a href="{{ route('admin.areas.twin', $area) }}" aria-label="Exit replay" title="Exit replay"><i data-lucide="x"></i><span>Exit</span></a>
        </div>
    </header>

    <div class="cc-workspace cc-replay-workspace">
        <section class="cc-stage" data-command-stage data-replay-stage aria-label="{{ $area->name }} incident replay digital twin">
            <header class="cc-stage-heading">
                <p>{{ $area->code }} / {{ $replay['plan']['name'] ?? 'PLAN UNAVAILABLE' }}</p>
                <h1>Incident Replay Theatre</h1>
                <span>{{ $replayAlert['node_code'] ?? 'Unknown node' }} &bull; {{ $replayAlert['zone_name'] ?? 'Incident zone not configured' }}</span>
            </header>

            @if($plan)
                <div class="cc-floor-shell">
                    @if($plan->image_path)<img src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }} floor plan">@endif
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="{{ $plan->name }} replay zone map">
                        @foreach($plan->zones as $zone)
                            <polygon tabindex="0" data-replay-zone="{{ $zone->id }}" class="cc-zone {{ $zone->id === $incidentZoneId ? 'is-replay-incident' : '' }}" aria-label="{{ $zone->name }}{{ $zone->id === $incidentZoneId ? ' - incident zone' : '' }}" points="{{ collect($zone->polygon)->map(fn($point) => ($point[0] * 100).','.($point[1] * 100))->implode(' ') }}" />
                            <text class="cc-zone-label" x="{{ collect($zone->polygon)->avg(fn($point) => $point[0]) * 100 }}" y="{{ collect($zone->polygon)->avg(fn($point) => $point[1]) * 100 }}">{{ $zone->name }}</text>
                        @endforeach
                    </svg>

                    @foreach($nodes->whereNotNull('map_x') as $node)
                        <span class="cc-marker cc-sensor-marker {{ $node->id === $replayAlert['node_id'] ? 'is-primary' : '' }}" data-replay-sensor="{{ $node->id }}" style="left:{{ $node->map_x * 100 }}%;top:{{ $node->map_y * 100 }}%" aria-label="Sensor {{ $node->node_code }}"><i data-lucide="radio-tower"></i><span>{{ $node->node_code }}</span></span>
                    @endforeach
                    @foreach($assets->whereNotNull('map_x') as $asset)
                        <span class="cc-marker cc-asset-marker {{ $affectedAssets->contains(fn($item) => (int) $item['asset_id'] === $asset->id) ? 'is-affected' : '' }}" data-replay-asset="{{ $asset->id }}" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" aria-label="Asset {{ $asset->asset_name }}"><i data-lucide="package"></i><span>{{ $asset->asset_name }}</span></span>
                    @endforeach
                    @if($incidentNode?->map_x !== null)<div class="cc-risk-field" data-replay-risk style="left:{{ $incidentNode->map_x * 100 }}%;top:{{ $incidentNode->map_y * 100 }}%" aria-hidden="true"></div>@endif
                </div>
            @else
                <div class="cc-replay-map-missing"><i data-lucide="map"></i><h2>Floor plan unavailable</h2><p>The retained incident evidence remains available below.</p></div>
            @endif
        </section>

        <aside class="cc-rail cc-replay-rail" aria-label="Replay evidence">
            <div class="cc-rail-state">
                <span class="cc-state-dot" aria-hidden="true"></span>
                <div><small>Selected state</small><h2 data-replay-state-label>{{ $firstEvent ? ucfirst(str_replace('_', ' ', $firstEvent['type'])) : 'Evidence unavailable' }}</h2></div>
                <strong>{{ $replayAlert['severity'] }}</strong>
            </div>

            <section class="cc-incident-summary">
                <div><span>{{ $replayAlert['reference'] }}</span><strong>{{ strtoupper($replayAlert['source']) }}</strong></div>
                <h3>{{ $replayAlert['type'] }}</h3>
                <dl><dt>Area</dt><dd>{{ $replayAlert['area_name'] }}</dd><dt>Zone</dt><dd>{{ $replayAlert['zone_name'] ?? 'Not configured' }}</dd><dt>Sensor</dt><dd>{{ $replayAlert['node_code'] ?? 'Unknown' }}</dd><dt>Selected time</dt><dd data-replay-evidence-time>{{ $firstEvent ? \Illuminate\Support\Carbon::parse($firstEvent['occurred_at'])->timezone(config('app.operational_timezone'))->format('H:i:s') : 'Unavailable' }}</dd></dl>
            </section>

            @if($replayDrill)
            <section class="cc-incident-summary" data-replay-drill-evidence>
                <div><span>DRILL</span><strong>{{ strtoupper($replayDrill['source']) }}</strong></div>
                <h3>{{ $replayDrill['reference'] }}</h3>
                <dl><dt>Status</dt><dd>{{ $replayDrill['status'] }}</dd><dt>Outcome</dt><dd>{{ $replayDrill['resolution_outcome'] ?: 'Unavailable' }}</dd><dt>Demo Rating</dt><dd>{{ $replayDrill['demo_rating'] !== null ? $replayDrill['demo_rating'].' / 100' : 'Unavailable' }}</dd></dl>
                @if($replayDrill['scorecard_snapshot'])<a class="cc-replay-scorecard-link" href="{{ route('admin.safety-drills.scorecard', $replayDrill['id']) }}"><i data-lucide="badge-check"></i>Open stored Scorecard</a>@endif
            </section>
            @endif

            <section class="cc-replay-reading" aria-label="Retained sensor reading">
                <h3>Retained sensor evidence</h3>
                <div><span>Temperature</span><strong data-replay-temperature>{{ $firstSample ? number_format($firstSample['temperature'], 1).' C' : 'Unavailable' }}</strong></div>
                <div><span>Smoke</span><strong data-replay-smoke>{{ $firstSample ? $firstSample['smoke_level'].' ppm' : 'Unavailable' }}</strong></div>
                <div><span>Flame</span><strong data-replay-flame>{{ $firstSample ? ($firstSample['flame_detected'] ? 'Detected' : 'Not detected') : 'Unavailable' }}</strong></div>
            </section>

            <section class="cc-evidence cc-replay-explanation">
                <h3>Why was this alert triggered?</h3>
                <p>{{ $replay['explanation']['summary'] }}</p>
                @foreach($replay['explanation']['conditions'] as $condition)<div><i data-lucide="triangle-alert"></i><span>{{ $condition }}</span></div>@endforeach
            </section>

            <section class="cc-replay-event-detail">
                <h3>Evidence at selected time</h3>
                <p data-replay-event-label>{{ $firstEvent['label'] ?? 'No retained event' }}</p>
                <small data-replay-event-detail>{{ $firstEvent ? ucfirst(str_replace('_', ' ', $firstEvent['type'])) : 'Evidence unavailable' }}</small>
            </section>

            <section class="cc-replay-missing" @if(empty($replay['missing_evidence'])) hidden @endif>
                <h3>Evidence limitations</h3>
                @foreach($replay['missing_evidence'] as $message)<p>{{ $message }}</p>@endforeach
            </section>
        </aside>
    </div>

    <footer class="cc-replay-timeline" aria-label="Incident replay timeline">
        <div class="cc-replay-controls">
            <button type="button" data-replay-restart aria-label="Restart incident replay" title="Restart"><i data-lucide="rotate-ccw"></i></button>
            <button type="button" data-replay-previous aria-label="Previous replay event" title="Previous event"><i data-lucide="skip-back"></i></button>
            <button type="button" data-replay-play aria-label="Play incident replay" title="Play"><i data-lucide="play"></i></button>
            <button type="button" data-replay-next aria-label="Next replay event" title="Next event"><i data-lucide="skip-forward"></i></button>
        </div>
        <div class="cc-replay-track">
            <input data-replay-scrubber type="range" min="0" max="{{ max(1, $duration * 1000) }}" value="0" step="100" aria-label="Incident replay position" aria-valuemin="0" aria-valuemax="{{ max(1, $duration * 1000) }}" aria-valuenow="0">
            <div class="cc-replay-markers" aria-label="Retained incident events">
                @foreach($replayEvents as $event)
                    @php($offset = max(0, $startsAt->diffInMilliseconds(\Illuminate\Support\Carbon::parse($event['occurred_at']), false)))
                    <button type="button" data-replay-event data-replay-offset="{{ $offset }}" style="left:{{ $duration > 0 ? min(100, ($offset / ($duration * 1000)) * 100) : 0 }}%" aria-label="{{ $event['label'] }} at {{ \Illuminate\Support\Carbon::parse($event['occurred_at'])->timezone(config('app.operational_timezone'))->format('H:i:s') }}" title="{{ $event['label'] }}"><span></span></button>
                @endforeach
            </div>
        </div>
        <label class="cc-replay-speed"><span>Speed</span><select data-replay-speed aria-label="Replay speed"><option value="0.5">0.5x</option><option value="1" selected>1x</option><option value="2">2x</option></select></label>
    </footer>
</div>
