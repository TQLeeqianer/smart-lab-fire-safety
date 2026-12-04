<div class="twin-builder" data-builder-root>
    <style>
        .twin-builder{--ink:var(--ios-label);--muted:var(--ios-label-3);--line:var(--ios-separator-soft);--blue:var(--ios-accent);color:var(--ink)}
        .builder-header,.builder-shell,.builder-panel,.builder-map,.builder-inspector{border:0;background:var(--ios-surface);border-radius:18px;box-shadow:var(--ios-card-shadow)}
        .builder-header{display:flex;align-items:center;justify-content:space-between;padding:22px 24px;margin-bottom:16px}
        .builder-header h1{font-size:28px;font-weight:700;letter-spacing:-.4px;margin:5px 0}.builder-header p,.builder-help{color:var(--muted);margin:0}.builder-back{color:var(--ios-accent-text);text-decoration:none;font-weight:600}
        .builder-status{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;border-radius:999px;background:var(--ios-warning-soft);color:var(--ios-warning-text);font-size:13px;font-weight:600}.builder-status::before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor}.builder-status.is-published{background:var(--ios-success-soft);color:var(--ios-success-text)}
        .builder-shell{display:grid;grid-template-columns:220px minmax(0,1fr);min-height:650px;overflow:hidden}.builder-steps{display:grid;align-content:start;gap:4px;background:var(--ios-surface-2);padding:16px 10px}.builder-step{display:grid;grid-template-columns:30px 1fr;gap:10px;align-items:center;width:100%;padding:10px;border:0;background:transparent;color:var(--ios-label);text-align:left;border-radius:12px;font-weight:600;cursor:pointer}.builder-step span{display:grid;place-items:center;width:28px;height:28px;border-radius:50%;background:var(--ios-fill);color:var(--ios-label-3);font-size:13px}.builder-step.is-available span{background:var(--ios-accent);color:var(--ios-on-accent)}.builder-step.is-active{background:var(--ios-surface);box-shadow:var(--ios-card-shadow)}.builder-step small{display:block;color:var(--muted);font-weight:400;margin-top:2px}
        .builder-content{padding:20px;min-width:0}.builder-grid{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:16px}.builder-panel{padding:20px}.builder-panel h2{font-size:20px;font-weight:700;margin:0 0 5px}.builder-form{display:grid;gap:13px;margin-top:18px}.builder-form label{display:grid;gap:6px;font-size:13px;font-weight:600}.builder-form input,.builder-form select{height:44px;border:0;border-radius:10px;padding:0 12px;background:var(--ios-surface-2);color:var(--ink);outline:0}.builder-form input:focus,.builder-form select:focus{box-shadow:0 0 0 2px var(--ios-accent)}.builder-form input[type=file]{height:auto;padding:10px}.builder-row{display:flex;gap:9px;align-items:center;flex-wrap:wrap}.builder-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:44px;padding:0 18px;border:0;border-radius:12px;background:color-mix(in srgb,var(--ios-accent) 14%,transparent);color:var(--ios-accent-text);font-size:15px;font-weight:600;cursor:pointer}.builder-button.primary{background:var(--ios-accent);color:var(--ios-on-accent)}.builder-button.danger{background:var(--ios-danger-soft);color:var(--ios-danger-text)}.builder-button:active{transform:var(--ios-press)}.builder-button:disabled{opacity:.45;cursor:not-allowed}.builder-future{padding:14px;border-radius:12px;background:var(--ios-surface-2)}.builder-future strong,.builder-future span{display:block}.builder-future span{color:var(--muted);font-size:13px;margin-top:4px}
        .builder-map{position:relative;overflow:hidden;min-height:430px;background-color:var(--ios-surface-2);background-image:linear-gradient(var(--ios-separator-soft) 1px,transparent 1px),linear-gradient(90deg,var(--ios-separator-soft) 1px,transparent 1px);background-size:24px 24px;box-shadow:none;cursor:crosshair}.builder-map img{width:100%;height:100%;min-height:430px;object-fit:contain;display:block}.builder-map svg{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}.builder-map polygon{fill:color-mix(in srgb,var(--ios-accent) 14%,transparent);stroke:var(--ios-accent);stroke-width:.55}.builder-map polygon.is-exit{fill:color-mix(in srgb,var(--ios-success) 16%,transparent);stroke:var(--ios-success)}.builder-map text{font-size:3px;font-weight:700;fill:var(--ios-label)}.builder-preview{fill:color-mix(in srgb,var(--ios-warning) 18%,transparent);stroke:var(--ios-warning);stroke-width:.6;stroke-dasharray:2 1}.builder-marker{position:absolute;transform:translate(-50%,-50%);display:grid;place-items:center;width:30px;height:30px;border:2px solid var(--ios-surface);border-radius:50%;background:var(--ios-accent);color:var(--ios-on-accent);box-shadow:0 2px 7px rgba(0,0,0,.22)}.builder-marker.asset{background:var(--ios-indigo);color:#fff}.builder-inspector{padding:18px}.builder-inspector h3{margin:0 0 12px;font-weight:700}.builder-list{display:grid;gap:0;border-radius:12px;overflow:hidden;background:var(--ios-surface-2)}.builder-list button,.builder-list-item{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;border:0;border-bottom:.5px solid var(--line);background:transparent;color:var(--ink);padding:12px;text-align:left}.builder-list>:last-child{border-bottom:0}.builder-list button{cursor:pointer}.builder-list small{color:var(--muted)}.builder-chip{display:inline-flex;padding:3px 9px;border-radius:999px;background:color-mix(in srgb,var(--ios-accent) 15%,transparent);color:var(--ios-accent-text);font-size:12px;font-weight:600}
        .builder-alert{padding:12px 14px;border-radius:12px;background:var(--ios-danger-soft);color:var(--ios-danger-text);margin:12px 0}.builder-success{padding:12px 14px;border-radius:12px;background:var(--ios-success-soft);color:var(--ios-success-text);margin:12px 0}.readiness-group{border-top:.5px solid var(--line);padding:14px 0}.readiness-group h3{margin:0 0 8px}.readiness-group li{margin:6px 0;color:var(--ios-danger-text)}.readiness-ready{padding:16px;border-radius:12px;background:var(--ios-success-soft);color:var(--ios-success-text)}.builder-footer{display:flex;justify-content:space-between;gap:12px;margin-top:18px;padding-top:16px;border-top:.5px solid var(--line)}
        @media(max-width:1200px){.builder-shell{grid-template-columns:1fr}.builder-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));overflow:hidden}.builder-step{min-width:0}.builder-grid{grid-template-columns:1fr}.builder-header{align-items:flex-start;gap:12px;flex-direction:column}}
    </style>

    <header class="builder-header">
        <div>
            <x-admin.breadcrumb :items="array_values(array_filter([['Places', route('admin.places')], $area->building_id ? [$area->buildingName(), route('admin.buildings.twin', $area->building_id)] : null, [$area->name, null]]))" />
            <h1>{{ $area->name }}: edit layout</h1>
            <x-admin.room-views :room="$area" active="layout" />
            <p>Build a verified 2.5D safety map from this room's saved data.</p>
        </div>
        <span class="builder-status {{ $plan?->status === 'Published' ? 'is-published' : '' }}">{{ $plan?->status ?? 'Not started' }}</span>
    </header>

    @if($successMessage)<div class="builder-success">{{ $successMessage }}</div>@endif
    @error('step')<div class="builder-alert">{{ $message }}</div>@enderror
    @error('readiness')<div class="builder-alert">{{ $message }}</div>@enderror

    <div class="builder-shell">
        <nav class="builder-steps" aria-label="Twin Builder steps">
            @foreach([1 => ['Floor Plan','Upload source'],2 => ['Zones & Exit','Draw boundaries'],3 => ['Sensors','Place devices'],4 => ['Assets','Map inventory'],5 => ['Readiness','Verify & publish']] as $number => [$label,$hint])
                <button type="button" wire:click="goToStep({{ $number }})" class="builder-step {{ $currentStep === $number ? 'is-active' : '' }} {{ $number <= $currentStep ? 'is-available' : '' }}">
                    <span>{{ $number }}</span><strong>{{ $label }}<small>{{ $hint }}</small></strong>
                </button>
            @endforeach
        </nav>

        <main class="builder-content">
            @if($roomOnlyPlan)<div class="builder-alert">This room still uses a plan made only for itself. Upload this floor's plan in step 1 to move it onto the shared floor plan; zones on the old plan stay with it and need to be drawn again.</div>@endif
            @if($currentStep === 1)
                <section class="builder-panel">
                    <h2>1. Floor Plan</h2><p class="builder-help">Upload the approved plan for {{ $area->buildingName() ?: 'this building' }}{{ $area->floor ? ', '.$area->floor.' floor' : '' }}. Every room on this floor shares it.</p>
                    <div class="builder-form">
                        <label>Plan name<input type="text" wire:model="planName"></label>
                        <label>Floor-plan image<input type="file" wire:model="planImage" accept="image/*"></label>
                        @error('planName')<div class="builder-alert">{{ $message }}</div>@enderror
                        @error('planImage')<div class="builder-alert">{{ $message }}</div>@enderror
                        @error('planReplacement')<div class="builder-alert">{{ $message }}</div>@enderror
                        @if($planReplacementPending)
                            <div class="builder-alert"><strong>Replacing the image clears every saved sensor and asset position{{ $sharedRoomCount ? ' in this room and '.$sharedRoomCount.' other '.\Illuminate\Support\Str::plural('room', $sharedRoomCount).' on this floor plan' : '' }}, and moves the plan back to Draft.</strong><div class="builder-row"><button type="button" class="builder-button danger" wire:click="confirmPlanReplacement">Confirm replacement</button></div></div>
                        @endif
                        <button type="button" class="builder-button primary" wire:click="savePlan">Save floor plan</button>
                        <button type="button" class="builder-future" data-camera-scan disabled aria-disabled="true"><strong>Camera Scan</strong><span>Future Enhancement &bull; Not implemented</span></button>
                    </div>
                </section>
            @else
                <div class="builder-grid">
                    <section>
                        <div class="builder-map twin-builder-stage" data-builder-map data-twin-reveal-root>
                            <div class="twin-plan-frame {{ $viewport ? 'is-cropped' : '' }}" data-plan-frame style="--plan-aspect: {{ ($plan?->imageAspectRatio() ?? 1.6) * ($viewport ? $viewport['w'] / $viewport['h'] : 1) }}">
                            <div class="twin-plan-canvas" data-plan-canvas @if($viewport) style="left: {{ -$viewport['x'] / $viewport['w'] * 100 }}%; top: {{ -$viewport['y'] / $viewport['h'] * 100 }}%; width: {{ 100 / $viewport['w'] }}%; height: {{ 100 / $viewport['h'] }}%; --plan-text-scale: {{ min($viewport['w'], $viewport['h']) }}" @endif>
                            @if($plan?->image_path)<img class="twin-reveal-layer" data-twin-reveal="plan" src="{{ Storage::url($plan->image_path) }}" alt="{{ $plan->name }}">@endif
                            <svg class="twin-reveal-layer" data-twin-reveal="zones" viewBox="0 0 100 100" preserveAspectRatio="none">
                                @foreach($zones as $zone)
                                    <polygon class="{{ $zone->zone_type === 'Exit' ? 'is-exit' : '' }}" points="{{ collect($zone->polygon)->map(fn($point) => ($point[0] * 100).','.($point[1] * 100))->implode(' ') }}"></polygon>
                                    <text x="{{ max(30, min(70, collect($zone->polygon)->avg(fn($point) => $point[0]) * 100)) }}" y="{{ collect($zone->polygon)->avg(fn($point) => $point[1]) * 100 }}">{{ $zone->name }}</text>
                                @endforeach
                                <polygon class="builder-preview" data-builder-preview points=""></polygon>
                            </svg>
                            @foreach($sensors->whereNotNull('map_x') as $sensor)<span class="builder-marker twin-reveal-layer" data-twin-reveal="sensors" style="left:{{ $sensor->map_x * 100 }}%;top:{{ $sensor->map_y * 100 }}%" title="{{ $sensor->node_code }}">S</span>@endforeach
                            @foreach($assets->whereNotNull('map_x') as $asset)<span class="builder-marker asset twin-reveal-layer" data-twin-reveal="assets" style="left:{{ $asset->map_x * 100 }}%;top:{{ $asset->map_y * 100 }}%" title="{{ $asset->asset_name }}">A</span>@endforeach
                            </div>
                            </div>
                        </div>
                        <div class="builder-footer"><button type="button" class="builder-button" wire:click="goToStep({{ max(1, $currentStep - 1) }})">Previous</button>@if($currentStep < 5)<button type="button" class="builder-button primary" wire:click="goToStep({{ $currentStep + 1 }})">Continue</button>@endif</div>
                    </section>

                    <aside class="builder-inspector">
                        @if($currentStep === 2)
                            <h3>Zones &amp; Exit</h3><p class="builder-help">Click at least three map points, then save the boundary.</p>
                            <div class="builder-form">
                                <label>Zone name<input wire:model="zoneName" type="text"></label>
                                <label>Zone type<select wire:model="zoneType"><option>Operational</option><option>Hazard</option><option>Exit</option></select></label>
                                <label>Risk<select wire:model="zoneRisk"><option>Low</option><option>Medium</option><option>High</option><option>Critical</option></select></label>
                                <div class="builder-row"><button type="button" class="builder-button primary" data-save-zone>Save zone</button><button type="button" class="builder-button" data-clear-zone>Clear points</button></div>
                            </div>
                            <div class="builder-list" style="margin-top:16px">@foreach($zones as $zone)<div class="builder-list-item"><span><strong>{{ $zone->name }}</strong><small>{{ $zone->zone_type }} &bull; {{ $zone->baseline_risk_level }}</small></span><span class="builder-chip">{{ count($zone->polygon) }} pts</span></div>@endforeach</div>
                        @elseif($currentStep === 3)
                            <h3>Place sensors</h3><p class="builder-help">Choose a sensor, then click its exact location on the plan.</p>
                            @error('placement')<div class="builder-alert">{{ $message }}</div>@enderror
                            <div class="builder-list">@forelse($sensors as $sensor)<button type="button" data-place-kind="sensor" data-place-id="{{ $sensor->id }}"><span><strong>{{ $sensor->node_code }}</strong><small>{{ $sensor->floorPlanZone?->name ?? 'Not positioned' }}</small></span><span class="builder-chip">{{ $sensor->node_status }}</span></button>@empty<div class="builder-help">No sensors belong to this room.</div>@endforelse</div>
                        @elseif($currentStep === 4)
                            <h3>Place assets</h3><p class="builder-help">Choose an asset, then click its physical location on the plan.</p>
                            @error('placement')<div class="builder-alert">{{ $message }}</div>@enderror
                            <div class="builder-list">@forelse($assets as $asset)<button type="button" data-place-kind="asset" data-place-id="{{ $asset->id }}"><span><strong>{{ $asset->asset_name }}</strong><small>{{ $asset->floorPlanZone?->name ?? 'Not positioned' }}</small></span><span class="builder-chip">{{ $asset->asset_status }}</span></button>@empty<div class="builder-help">No assets belong to this room.</div>@endforelse</div>
                        @else
                            <h3>Readiness</h3><p class="builder-help">Every blocker is calculated from saved database state.</p>
                            @if($readiness['is_ready'])
                                <div class="readiness-ready"><strong>Ready to publish</strong><p>Plan, zones, exits, sensors and assets are valid.</p></div>
                            @else
                                @foreach(['plan' => 'Floor Plan','zones' => 'Zones & Exit','sensors' => 'Sensors','assets' => 'Assets'] as $group => $label)
                                    @if($groupedChecks->has($group))<section class="readiness-group" data-readiness-group="{{ $group }}"><h3>{{ $label }}</h3><ul>@foreach($groupedChecks[$group] as $check)<li>{{ $check['message'] }}</li>@endforeach</ul></section>@endif
                                @endforeach
                            @endif
                            @if($sharedRoomCount)<p class="builder-help">This floor plan is shared with {{ $sharedRoomCount }} other {{ \Illuminate\Support\Str::plural('room', $sharedRoomCount) }}. Publishing makes the whole floor visible to viewers.</p>@endif
                            <button type="button" class="builder-button primary" wire:click="publish" {{ $readiness['is_ready'] ? '' : 'disabled' }}>Publish Twin</button>
                        @endif
                    </aside>
                </div>
            @endif
        </main>
    </div>
</div>

@script
<script>
(() => {
    // Delegated from the component root so buttons rendered after a step change or upload keep working.
    const root = $wire.$el;
    let points = [];
    let placement = null;
    const draw = () => root.querySelector('[data-builder-preview]')?.setAttribute('points', points.map(point => `${point[0] * 100},${point[1] * 100}`).join(' '));
    root.addEventListener('click', event => {
        const placeButton = event.target.closest('[data-place-kind]');
        if (placeButton) {
            placement = {kind: placeButton.dataset.placeKind, id: Number(placeButton.dataset.placeId)};
            root.querySelectorAll('[data-place-kind]').forEach(button => button.classList.toggle('is-selected', button === placeButton));
            return;
        }
        if (event.target.closest('[data-save-zone]')) {
            $wire.saveZone(points);
            points = [];
            draw();
            return;
        }
        if (event.target.closest('[data-clear-zone]')) {
            points = [];
            draw();
            return;
        }
        const frame = event.target.closest('[data-plan-frame]');
        if (!frame || event.target.closest('.builder-marker')) return;
        // On a shared floor plan the frame shows only this room, so map clicks against the full plan inside it.
        const rect = (frame.querySelector('[data-plan-canvas]') ?? frame).getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const y = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        if (placement) {
            $wire.positionEntity(placement.kind, placement.id, x, y, null);
            placement = null;
            return;
        }
        if ($wire.currentStep === 2) { points.push([x, y]); draw(); }
    });
})();
</script>
@endscript
