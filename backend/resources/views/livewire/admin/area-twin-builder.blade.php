<div class="twin-builder" data-builder-root>
    <style>
        .twin-builder{--ink:#172033;--muted:#667085;--line:#d8dee9;--blue:#0969da;--navy:#0d1b2a;color:var(--ink)}
        .builder-header,.builder-shell,.builder-panel,.builder-map,.builder-inspector{border:1px solid var(--line);background:#fff;border-radius:8px}
        .builder-header{display:flex;align-items:center;justify-content:space-between;padding:20px 24px;margin-bottom:16px}
        .builder-header h1{font-size:28px;margin:5px 0}.builder-header p,.builder-help{color:var(--muted);margin:0}.builder-back{color:var(--blue);text-decoration:none;font-weight:700}
        .builder-status{display:inline-flex;align-items:center;gap:7px;padding:7px 10px;border:1px solid var(--line);border-radius:999px;font-weight:700}.builder-status::before{content:"";width:8px;height:8px;border-radius:50%;background:#f59e0b}.builder-status.is-published::before{background:#059669}
        .builder-shell{display:grid;grid-template-columns:210px minmax(0,1fr);min-height:650px;overflow:hidden}.builder-steps{background:var(--navy);padding:18px 12px}.builder-step{display:grid;grid-template-columns:30px 1fr;gap:10px;align-items:center;width:100%;padding:12px 10px;border:0;background:transparent;color:#bac6d5;text-align:left;border-radius:6px;cursor:pointer}.builder-step span{display:grid;place-items:center;width:28px;height:28px;border:1px solid #59687a;border-radius:50%}.builder-step.is-active{background:#15324e;color:#fff}.builder-step.is-available span{border-color:#45a3ff;color:#fff}.builder-step small{display:block;color:#8493a5;margin-top:2px}
        .builder-content{padding:20px;min-width:0}.builder-grid{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:16px}.builder-panel{padding:18px}.builder-panel h2{font-size:21px;margin:0 0 5px}.builder-form{display:grid;gap:13px;margin-top:18px}.builder-form label{display:grid;gap:6px;font-weight:700}.builder-form input,.builder-form select{height:42px;border:1px solid #bfc8d6;border-radius:6px;padding:0 11px;background:#fff;color:var(--ink)}.builder-form input[type=file]{height:auto;padding:10px}.builder-row{display:flex;gap:9px;align-items:center;flex-wrap:wrap}.builder-button{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:40px;padding:0 14px;border:1px solid #b9c4d2;border-radius:6px;background:#fff;color:var(--ink);font-weight:700;cursor:pointer}.builder-button.primary{background:var(--blue);border-color:var(--blue);color:#fff}.builder-button.danger{border-color:#ef4444;color:#b42318}.builder-button:disabled{opacity:.45;cursor:not-allowed}.builder-future{padding:14px;border:1px dashed #98a6b8;border-radius:6px;background:#f7f9fc}.builder-future strong,.builder-future span{display:block}.builder-future span{color:var(--muted);font-size:13px;margin-top:4px}
        .builder-map{position:relative;overflow:hidden;min-height:430px;background-color:#eef3f8;background-image:linear-gradient(#dfe6ef 1px,transparent 1px),linear-gradient(90deg,#dfe6ef 1px,transparent 1px);background-size:24px 24px;cursor:crosshair}.builder-map img{width:100%;height:100%;min-height:430px;object-fit:contain;display:block}.builder-map svg{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}.builder-map polygon{fill:rgba(9,105,218,.13);stroke:#0969da;stroke-width:.55}.builder-map polygon.is-exit{fill:rgba(5,150,105,.16);stroke:#059669}.builder-map text{font-size:3px;font-weight:700;fill:#172033}.builder-preview{fill:rgba(245,158,11,.18);stroke:#d97706;stroke-width:.6;stroke-dasharray:2 1}.builder-marker{position:absolute;transform:translate(-50%,-50%);display:grid;place-items:center;width:30px;height:30px;border:2px solid #fff;border-radius:50%;background:#0969da;color:#fff;box-shadow:0 2px 7px rgba(17,24,39,.22)}.builder-marker.asset{background:#7c3aed}.builder-inspector{padding:16px}.builder-inspector h3{margin:0 0 12px}.builder-list{display:grid;gap:8px}.builder-list button,.builder-list-item{display:flex;align-items:center;justify-content:space-between;gap:10px;width:100%;border:1px solid var(--line);border-radius:6px;background:#fff;padding:10px;text-align:left}.builder-list button{cursor:pointer}.builder-list small{color:var(--muted)}.builder-chip{display:inline-flex;padding:4px 7px;border-radius:999px;background:#edf4ff;color:#175cd3;font-size:12px;font-weight:700}
        .builder-alert{padding:11px 13px;border:1px solid #f6c6c6;border-radius:6px;background:#fff5f5;color:#a61b1b;margin:12px 0}.builder-success{padding:11px 13px;border:1px solid #a9dfc5;border-radius:6px;background:#ecfdf3;color:#067647;margin:12px 0}.readiness-group{border-top:1px solid var(--line);padding:14px 0}.readiness-group h3{margin:0 0 8px}.readiness-group li{margin:6px 0;color:#b42318}.readiness-ready{padding:18px;border:1px solid #a9dfc5;background:#ecfdf3;border-radius:6px;color:#067647}.builder-footer{display:flex;justify-content:space-between;gap:12px;margin-top:18px;padding-top:16px;border-top:1px solid var(--line)}
        @media(max-width:1200px){.builder-shell{grid-template-columns:1fr}.builder-steps{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));overflow:hidden}.builder-step{min-width:0}.builder-grid{grid-template-columns:1fr}.builder-header{align-items:flex-start;gap:12px;flex-direction:column}}
    </style>

    <header class="builder-header">
        <div>
            <a wire:navigate class="builder-back" href="{{ route('admin.areas.twin', $area) }}">&larr; Back to Digital Twin</a>
            <h1>{{ $area->name }} Twin Builder</h1>
            <p>Build a verified 2.5D safety map from persisted area data.</p>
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
            @if($currentStep === 1)
                <section class="builder-panel">
                    <h2>1. Floor Plan</h2><p class="builder-help">Upload the approved plan used as the map coordinate system.</p>
                    <div class="builder-form">
                        <label>Plan name<input type="text" wire:model="planName"></label>
                        <label>Floor-plan image<input type="file" wire:model="planImage" accept="image/*"></label>
                        @error('planName')<div class="builder-alert">{{ $message }}</div>@enderror
                        @error('planImage')<div class="builder-alert">{{ $message }}</div>@enderror
                        @error('planReplacement')<div class="builder-alert">{{ $message }}</div>@enderror
                        @if($planReplacementPending)
                            <div class="builder-alert"><strong>Replacing the image clears every saved sensor and asset position.</strong><div class="builder-row"><button type="button" class="builder-button danger" wire:click="confirmPlanReplacement">Confirm replacement</button></div></div>
                        @endif
                        <button type="button" class="builder-button primary" wire:click="savePlan">Save floor plan</button>
                        <button type="button" class="builder-future" data-camera-scan disabled aria-disabled="true"><strong>Camera Scan</strong><span>Future Enhancement &bull; Not implemented</span></button>
                    </div>
                </section>
            @else
                <div class="builder-grid">
                    <section>
                        <div class="builder-map twin-builder-stage" data-builder-map data-twin-reveal-root>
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
                            <div class="builder-list">@forelse($sensors as $sensor)<button type="button" data-place-kind="sensor" data-place-id="{{ $sensor->id }}"><span><strong>{{ $sensor->node_code }}</strong><small>{{ $sensor->floorPlanZone?->name ?? 'Not positioned' }}</small></span><span class="builder-chip">{{ $sensor->node_status }}</span></button>@empty<div class="builder-help">No sensors belong to this area.</div>@endforelse</div>
                        @elseif($currentStep === 4)
                            <h3>Place assets</h3><p class="builder-help">Choose an asset, then click its physical location on the plan.</p>
                            @error('placement')<div class="builder-alert">{{ $message }}</div>@enderror
                            <div class="builder-list">@forelse($assets as $asset)<button type="button" data-place-kind="asset" data-place-id="{{ $asset->id }}"><span><strong>{{ $asset->asset_name }}</strong><small>{{ $asset->floorPlanZone?->name ?? 'Not positioned' }}</small></span><span class="builder-chip">{{ $asset->asset_status }}</span></button>@empty<div class="builder-help">No assets belong to this area.</div>@endforelse</div>
                        @else
                            <h3>Readiness</h3><p class="builder-help">Every blocker is calculated from saved database state.</p>
                            @if($readiness['is_ready'])
                                <div class="readiness-ready"><strong>Ready to publish</strong><p>Plan, zones, exits, sensors and assets are valid.</p></div>
                            @else
                                @foreach(['plan' => 'Floor Plan','zones' => 'Zones & Exit','sensors' => 'Sensors','assets' => 'Assets'] as $group => $label)
                                    @if($groupedChecks->has($group))<section class="readiness-group" data-readiness-group="{{ $group }}"><h3>{{ $label }}</h3><ul>@foreach($groupedChecks[$group] as $check)<li>{{ $check['message'] }}</li>@endforeach</ul></section>@endif
                                @endforeach
                            @endif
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
    const root = $wire.$el;
    const map = root.querySelector('[data-builder-map]');
    if (!map) return;
    let points = [];
    let placement = null;
    const preview = map.querySelector('[data-builder-preview]');
    const draw = () => preview?.setAttribute('points', points.map(point => `${point[0] * 100},${point[1] * 100}`).join(' '));
    root.querySelectorAll('[data-place-kind]').forEach(button => button.addEventListener('click', () => {
        placement = {kind: button.dataset.placeKind, id: Number(button.dataset.placeId)};
    }));
    map.addEventListener('click', event => {
        if (event.target.closest('.builder-marker')) return;
        const rect = map.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width;
        const y = (event.clientY - rect.top) / rect.height;
        if (placement) {
            $wire.positionEntity(placement.kind, placement.id, x, y, null);
            placement = null;
            return;
        }
        if ($wire.currentStep === 2) { points.push([x, y]); draw(); }
    });
    root.querySelector('[data-save-zone]')?.addEventListener('click', () => {
        $wire.saveZone(points);
        points = [];
        draw();
    });
    root.querySelector('[data-clear-zone]')?.addEventListener('click', () => { points = []; draw(); });
})();
</script>
@endscript
