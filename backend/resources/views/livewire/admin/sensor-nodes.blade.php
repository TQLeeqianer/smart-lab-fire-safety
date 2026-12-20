{{-- Readings refresh every 5 seconds, but not while a form or a new device key is on screen. --}}
<div class="apple-collection-page" @unless($showForm || $generatedDeviceKey) wire:poll.5s @endunless>
    <header class="apple-page-header"><div><h1>All sensors</h1><p>Every sensor, the room it watches and its latest reading.</p></div><button class="apple-primary-button" wire:click="create" data-help="add-sensor"><i data-lucide="plus"></i>Add Sensor</button></header>
    <x-admin.section-tabs label="Places sections" :tabs="\App\Support\AdminNavigation::tabs('Places', auth()->user(), request())" />
    <section class="apple-summary-grid apple-sensor-summary">
        <article><span><i data-lucide="radio-tower"></i></span><p>Sensors in use</p><strong>{{ $activeNodeCount }}</strong></article>
        <article><span class="is-danger"><i data-lucide="triangle-alert"></i></span><p>In maintenance</p><strong>{{ $maintenanceNodeCount }}</strong></article>
        <article><span><i data-lucide="signal"></i></span><p>Online now</p><strong>{{ $monitoringNodeCount ? number_format(($onlineNodeCount / $monitoringNodeCount) * 100) : 0 }}%</strong></article>
    </section>
    <section class="apple-data-card sensor-forecast" data-help="sensor-forecast">
        <header class="apple-inventory-heading"><div><h2>May go offline soon</h2><p>Worked out from each sensor's battery, Wi-Fi signal and check-ins, so you can fix it before it drops out.</p></div></header>
        @forelse($forecast as $item)
            <article class="sensor-forecast__row is-{{ $item['risk'] }}" wire:key="forecast-{{ $item['node']->id }}">
                <div class="sensor-forecast__who"><b>{{ $item['node']->node_code }}</b><small>{{ $item['node']->area?->name ?? $item['node']->location }}</small><span class="apple-table-status {{ $item['risk'] === 'high' ? 'is-risk' : 'is-warn' }}">{{ $item['risk'] === 'high' ? 'Likely soon' : 'Watch' }}</span></div>
                <ul>@foreach($item['reasons'] as $reason)<li class="is-{{ $reason['risk'] }}"><span>{{ $reason['text'] }}</span><small>{{ $reason['advice'] }}</small></li>@endforeach</ul>
                @if($item['battery'] !== null)<div class="sensor-forecast__battery" aria-label="Battery {{ $item['battery'] }} percent"><span style="width: {{ max(2, $item['battery']) }}%"></span><small>{{ $item['battery'] }}%</small></div>@endif
            </article>
        @empty
            @if($silentNodes->isEmpty())
                <p class="sensor-forecast__ok"><i data-lucide="circle-check"></i>Every sensor is online and looks healthy: batteries, Wi-Fi and check-ins are fine.</p>
            @endif
        @endforelse
        @if($silentNodes->isNotEmpty())
            {{-- Offline sensors cannot be checked, so never say "all healthy" while one is silent. --}}
            <p class="sensor-forecast__unknown"><i data-lucide="circle-help"></i><span><b>Cannot check {{ $silentNodes->count() }} {{ str('sensor')->plural($silentNodes->count()) }}: {{ $silentNodes->pluck('node_code')->join(', ') }}.</b> {{ $silentNodes->count() === 1 ? 'It is' : 'They are' }} offline or {{ $silentNodes->count() === 1 ? 'has' : 'have' }} never sent a reading, so {{ $silentNodes->count() === 1 ? 'its' : 'their' }} health and {{ $silentNodes->count() === 1 ? 'its room are' : 'their rooms are' }} unknown. Check the power and Wi-Fi first.</span></p>
        @endif
    </section>
    <section class="apple-data-card sensor-forecast sensor-reading-check" data-help="sensor-reading-check">
        <header class="apple-inventory-heading"><div><h2>Readings that look wrong</h2><p>Each sensor's last {{ \App\Services\SensorReadingCheck::WINDOW_HOURS }} hours of readings, checked for a value that never changes, values a lab cannot have, sudden jumps and a flame sensor that never turns off.</p></div></header>
        @forelse($readingProblems as $item)
            <article class="sensor-forecast__row is-{{ $item['risk'] }}" wire:key="reading-check-{{ $item['node']->id }}">
                <div class="sensor-forecast__who"><b>{{ $item['node']->node_code }}</b><small>{{ $item['node']->area?->name ?? $item['node']->location }}</small><span class="apple-table-status {{ $item['risk'] === 'high' ? 'is-risk' : 'is-warn' }}">{{ $item['risk'] === 'high' ? 'Fix now' : 'Check' }}</span></div>
                <ul>@foreach($item['problems'] as $problem)<li class="is-{{ $problem['risk'] }}"><span>{{ $problem['text'] }}</span><small>{{ $problem['advice'] }}</small></li>@endforeach</ul>
                <a class="sensor-reading-check__link" href="{{ route('admin.sensor-nodes.history', $item['node']) }}" wire:navigate>See readings<i data-lucide="chevron-right"></i></a>
            </article>
        @empty
            @if($uncheckedNodes->isEmpty())
                <p class="sensor-forecast__ok"><i data-lucide="circle-check"></i>All readings look like a working sensor: nothing stuck, out of range or jumping.</p>
            @endif
        @endforelse
        @if($uncheckedNodes->isNotEmpty())
            <p class="sensor-forecast__unknown"><i data-lucide="circle-help"></i><span><b>Not checked: {{ $uncheckedNodes->pluck('node_code')->join(', ') }}.</b> Too few readings in the last {{ \App\Services\SensorReadingCheck::WINDOW_HOURS }} hours to tell whether {{ $uncheckedNodes->count() === 1 ? 'it works' : 'they work' }}. No readings is not the same as normal readings.</span></p>
        @endif
    </section>
    <section class="apple-data-card sensor-levels" id="alarm-levels" data-help="sensor-policy">
        <header class="apple-inventory-heading"><div><h2>Alarm levels</h2><p>When a sensor raises a fire alert. Every sensor uses the system-wide levels unless it has its own.</p></div></header>
        @if($levelsMessage)<p class="apple-action-success"><i data-lucide="circle-check"></i>{{ $levelsMessage }}</p>@endif
        @if($editingGlobal && $canEditGlobal)
            <form wire:submit="saveGlobalLevels" class="sensor-levels__form">
                <label>Temperature (°C)<input wire:model="globalTemperature" type="number" min="0.01" max="125" step="0.01">@error('globalTemperature')<small>{{ $message }}</small>@enderror</label>
                <label>Smoke<input wire:model="globalSmoke" type="number" min="0" max="4095">@error('globalSmoke')<small>{{ $message }}</small>@enderror</label>
                <label class="sensor-levels__check"><input wire:model="globalFlame" type="checkbox">Alert when a flame is seen</label>
                <div><button type="button" class="apple-secondary-button" wire:click="$set('editingGlobal', false)">Cancel</button><button type="submit" class="apple-primary-button">Save system-wide levels</button></div>
            </form>
        @else
            <div class="sensor-levels__global"><span><b>System-wide:</b> {{ rtrim(rtrim(number_format((float) $globalThresholds['temperature_threshold'], 1), '0'), '.') }} °C or smoke {{ $globalThresholds['smoke_threshold'] }}{{ $globalThresholds['flame_threshold'] ? ', or any flame' : '' }}</span>@if($canEditGlobal)<button type="button" class="apple-secondary-button" wire:click="$set('editingGlobal', true)">Edit</button>@endif</div>
        @endif
        @if($ownLevelNodes->isNotEmpty())
            <p class="sensor-levels__note">These sensors use their own levels, so the system-wide levels do not apply to them:</p>
            <ul class="sensor-levels__own">
                @foreach($ownLevelNodes as $node)
                    <li wire:key="own-levels-{{ $node->id }}"><span><b>{{ $node->node_code }}</b> {{ $node->area?->name }} · {{ rtrim(rtrim(number_format((float) $node->alarm_levels['temperature_threshold'], 1), '0'), '.') }} °C or smoke {{ $node->alarm_levels['smoke_threshold'] }}</span><span><a wire:navigate href="{{ route('admin.threshold-trial', ['sensor' => $node->id]) }}">Try other levels</a><button type="button" wire:click="followGlobal({{ $node->id }})" wire:confirm="Use the system-wide levels for {{ $node->node_code }}?">Use system-wide</button></span></li>
                @endforeach
            </ul>
        @endif
    </section>
    <div class="apple-table-controls admin-toolbar">
        <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search node code or location..."></label>
        @if($removedNodeCount || $showDeleted)<button type="button" class="apple-filter-button" wire:click="$toggle('showDeleted')"><i data-lucide="{{ $showDeleted ? 'eye-off' : 'eye' }}"></i>{{ $showDeleted ? 'Hide removed' : 'Show removed ('.$removedNodeCount.')' }}</button>@endif
    </div>
    <section class="apple-node-grid">
        @forelse($nodes as $node)
            @php($reading = $node->latestReading)
            <article wire:key="sensor-node-{{ $node->id }}" class="{{ $node->node_status === 'Warning' ? 'is-maintenance' : '' }}">
                @php($inactive = $node->trashed() || $node->node_status === 'Inactive')
                @php($state = $node->trashed() ? ['Removed', 'is-maintenance'] : ($node->node_status === 'Inactive' ? ['Deactivated', 'is-maintenance'] : ($node->node_status === 'Warning' ? ['In maintenance', 'is-maintenance'] : match ($node->connectivity_status) { 'Online' => ['Online', 'is-online'], 'Offline' => ['Offline', 'is-offline'], default => ['No data yet', 'is-maintenance'] })))
                <header>@if($node->trashed())<span class="apple-status-pill is-maintenance">Removed</span>@else<span class="apple-status-pill {{ $state[1] }}">{{ $state[0] }}</span><button wire:click="edit({{ $node->id }})" aria-label="Edit {{ $node->node_code }}"><i data-lucide="ellipsis-vertical"></i></button>@endif</header>
                <h2>{{ $node->node_code }}</h2><small>@if(isset($roomLinks[$node->area_id]))<a wire:navigate class="apple-room-link" href="{{ $roomLinks[$node->area_id] }}">{{ $node->area?->name }}</a> &middot; @elseif($node->area)<b>{{ $node->area->name }}</b> &middot; @endif{{ $node->location }}</small>
                {{-- A deactivated sensor shows no numbers: its last reading could look like a fire that is not happening. --}}
                <x-admin.node-sensors :reading="$reading" :levels="$node->alarm_levels" :inactive="$inactive" :stale="$node->connectivity_status === 'Offline'" />
                @unless($inactive)<p class="sensor-alarm-levels" data-alarm-levels="{{ $node->id }}">Alarms at <b>{{ rtrim(rtrim(number_format((float) $node->alarm_levels['temperature_threshold'], 1), '0'), '.') }} °C</b> or smoke <b>{{ $node->alarm_levels['smoke_threshold'] }}</b> · {{ $node->use_global_thresholds ? 'system-wide levels' : 'its own levels' }} <a wire:navigate href="{{ route('admin.threshold-trial', ['sensor' => $node->id]) }}">Change</a></p>@endunless
                <footer><span><i data-lucide="signal"></i>{{ $node->last_seen_at ? 'Last seen '.$node->last_seen_at->diffForHumans() : 'No reading' }}</span><div>@if($node->trashed())<button wire:click="restore({{ $node->id }})">Restore</button>@else<a wire:navigate href="{{ route('admin.sensor-nodes.history', $node) }}" data-help="sensor-history">History</a><button wire:click="edit({{ $node->id }})">Details</button><button wire:click="rotateDeviceKey({{ $node->id }})" wire:confirm="Rotate this device key? The old key will stop working." data-help="rotate-key">Rotate key</button>@if($node->node_status !== 'Inactive')<button class="apple-delete-button" wire:click="deactivate({{ $node->id }})" wire:confirm="Deactivate this sensor node?">Deactivate</button>@else<button class="apple-delete-button" wire:click="delete({{ $node->id }})" wire:confirm="Remove {{ $node->node_code }} from this list? Its readings and alerts are kept, and you can bring it back with Show removed.">Remove</button>@endif @endif</div></footer>
            </article>
        @empty <p class="apple-empty-state">No sensors found.</p>@endforelse
    </section>
    @if($generatedDeviceKey)<section class="apple-panel sensor-commissioning-result"><strong>Device key generated</strong><p>Copy this key into the matching ESP32 configuration now. It will not be shown again.</p><code>{{ $generatedDeviceKey }}</code><h3>Commissioning checklist</h3><ul><li>Flash firmware and insert the device key</li><li>Connect DHT22, MQ-2 and Flame Sensor</li><li>Send the first heartbeat and verify Live status</li><li>Run a supervised alarm test before deployment</li></ul><button type="button" class="apple-filter-button" wire:click="$set('generatedDeviceKey', null)">I have copied it</button></section>@endif
    @if($showForm)
        <div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer">
            <header><div><h2>{{ $editingId ? 'Edit Sensor Node' : 'Add Sensor Node' }}</h2><p>Register the physical device, room, credentials, and commissioning details.</p></div><button wire:click="$set('showForm', false)" aria-label="Close sensor form"><i data-lucide="x"></i></button></header>
            <form wire:submit="save">
                <section class="sensor-hardware-profile"><span><i data-lucide="cpu"></i>Default hardware profile</span><strong>ESP32 + DHT22 + MQ-2 + Flame Sensor</strong><small>Temperature/humidity, smoke/gas, and direct flame detection.</small></section>
                <label>Node Code<input wire:model="nodeCode" placeholder="NODE-LAB-001">@error('nodeCode')<small>{{ $message }}</small>@enderror</label>
                <label>Building<select wire:model.live="buildingId"><option value="">Legacy / unassigned building</option>@foreach($buildings as $building)<option value="{{ $building->id }}">{{ $building->code }} &middot; {{ $building->name }}</option>@endforeach</select>@error('buildingId')<small>{{ $message }}</small>@enderror</label>
                <label>Search Room<input wire:model.live.debounce.250ms="roomSearch" type="search" placeholder="Room name or code"></label>
                <label>Room<select wire:model="areaId"><option value="">Select room</option>@foreach($areas as $area)<option value="{{ $area->id }}">{{ $area->room_code ?: $area->code }} &middot; {{ $area->name }}</option>@endforeach</select>@error('areaId')<small>{{ $message }}</small>@enderror</label>
                <label>Installation Location<input wire:model="location" placeholder="e.g. North wall above emergency exit">@error('location')<small>{{ $message }}</small>@enderror</label>
                <div class="apple-form-grid"><label>Firmware Version<input wire:model="firmwareVersion" placeholder="1.0.0">@error('firmwareVersion')<small>{{ $message }}</small>@enderror</label><label>Last Calibrated<input wire:model="calibratedAt" type="date">@error('calibratedAt')<small>{{ $message }}</small>@enderror</label></div>
                <label>Node Status<select wire:model="nodeStatus"><option>Active</option><option>Warning</option><option>Inactive</option></select>@error('nodeStatus')<small>{{ $message }}</small>@enderror</label>
                <section class="sensor-policy-control">
                    <label class="sensor-policy-toggle"><span>Use global sensor policy</span><input wire:model.live="useGlobalThresholds" type="checkbox"></label>
                    @if($useGlobalThresholds)
                        <p>This sensor uses the system-wide alarm levels: {{ rtrim(rtrim(number_format($globalThresholds['temperature_threshold'], 1), '0'), '.') }} &deg;C, smoke {{ $globalThresholds['smoke_threshold'] }}, flame alarm {{ $globalThresholds['flame_threshold'] ? 'on' : 'off' }}.</p>
                    @else
                        <p>Override for this node only. Alerts and the simulator use these values.</p>
                        <div class="apple-form-grid"><label>Temperature (&deg;C)<input wire:model="temperatureThreshold" type="number" step="0.1" min="0" max="125">@error('temperatureThreshold')<small>{{ $message }}</small>@enderror</label><label>Smoke level<input wire:model="smokeThreshold" type="number" min="0" max="4095">@error('smokeThreshold')<small>{{ $message }}</small>@enderror</label></div>
                        <label class="sensor-policy-toggle"><span>Raise an alarm when flame is detected</span><input wire:model="flameThreshold" type="checkbox"></label>
                    @endif
                </section>
                <div class="sensor-node-form-actions"><button type="button" class="apple-filter-button" wire:click="$set('showForm', false)">Cancel</button><button type="submit" class="stitch-primary-action">Save &amp; Generate Key</button></div>
            </form>
        </aside></div>
    @endif
</div>
