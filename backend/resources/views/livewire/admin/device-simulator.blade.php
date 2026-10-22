<div class="apple-directory-page apple-simulator-page device-sim" data-device-simulator wire:ignore.self>
    <header class="apple-page-header"><div>@if(auth()->user()?->hasPermission('settings.manage'))<x-admin.breadcrumb :items="[['Settings', route('admin.settings')], ['Device simulator', null]]" />@endif<h1>Device simulator</h1><p>A virtual ESP32 that talks to the system exactly like the real board: same device key, same API, same alerts. When the board arrives, it takes over with no other change.</p></div></header>
    @if($scheduler['running'])
        <p class="device-sim__checks is-running" role="status"><i data-lucide="circle-check"></i><span>Background checks are running (last check {{ $scheduler['lastRun']->diffForHumans() }}), so disconnecting the board raises a Sensor Offline alert within about a minute.</span></p>
    @else
        <p class="device-sim__checks" role="status"><i data-lucide="triangle-alert"></i><span>Background checks are not running, so a sensor that stops reporting is never marked offline and unanswered alerts are not sent again. Start them with <code>php artisan schedule:work</code>, or run <code>composer dev</code>, which now starts them too.</span></p>
    @endif
    @if($nodes->isEmpty())
        <section class="apple-settings-card apple-simulator-card"><p class="apple-empty-state">There is no active sensor to simulate. <a wire:navigate href="{{ route('admin.sensor-nodes') }}">Add a sensor</a> first.</p></section>
    @else
        <section class="apple-settings-card apple-simulator-card" data-help="sim-connect">
            <h2 class="device-sim__title">1. Connect a virtual sensor</h2>
            <div class="apple-simulator-settings device-sim__connect">
                <label><span>Sensor</span><select wire:model.live="nodeId" data-device-sim-node>@foreach($nodes as $node)<option value="{{ $node->id }}" data-node-code="{{ $node->node_code }}" @selected($selectedNode?->id === $node->id)>{{ $node->node_code }}@if($node->area) &middot; {{ $node->area->name }}@endif</option>@endforeach</select></label>
                <label wire:ignore><span>Device key</span><input type="password" autocomplete="off" spellcheck="false" placeholder="Paste this sensor's device key" data-device-sim-key></label>
                <button type="button" class="apple-primary-button" data-device-sim-connect wire:ignore>Connect</button>
            </div>
            <p class="device-sim__hint">@if($selectedNode)<a wire:navigate class="device-sim__link" href="{{ route('admin.sensor-nodes.history', $selectedNode) }}">See {{ $selectedNode->node_code }}'s history</a> &middot; @endif No key at hand? <button type="button" class="device-sim__link" wire:click="generateKey" wire:confirm="Make a new key for this sensor? Its old key stops working, so a real board using it would need the new one.">Make a new key</button>. The key stays in this browser tab only.</p>
            @if($message)<p class="device-sim__message" role="status">{{ $message }}</p>@endif
        </section>
        <section class="apple-settings-card apple-simulator-card" wire:ignore data-help="sim-scenarios">
            <h2 class="device-sim__title">2. Choose what happens in the room</h2>
            <div class="apple-simulator-actions device-sim__scenarios">
                @foreach(['normal' => ['Normal', 'Steady room readings.'], 'overheat' => ['Equipment overheating', 'Heats up about 6 °C a minute until it passes the alarm level.'], 'fire' => ['Fire starting', 'Heat climbs about 15 °C a minute, smoke builds, then a flame after 90 seconds.'], 'smoulder' => ['Smouldering', 'Smoke keeps rising while the heat barely changes.'], 'recover' => ['Back to normal', 'Readings settle back down.']] as $scenario => [$label, $hint])
                    <button type="button" class="device-sim__scenario" data-device-sim-scenario="{{ $scenario }}" aria-pressed="false" disabled><strong>{{ $label }}</strong><small>{{ $hint }}</small></button>
                @endforeach
            </div>
            <div class="device-sim__live">
                <dl>
                    <div><dt>Temperature</dt><dd data-device-sim-value="temperature">--</dd></div>
                    <div><dt>Smoke</dt><dd data-device-sim-value="smoke">--</dd></div>
                    <div><dt>Flame</dt><dd data-device-sim-value="flame">--</dd></div>
                    <div><dt>Humidity</dt><dd data-device-sim-value="humidity">--</dd></div>
                </dl>
                <p><b data-device-sim-value="status">Not connected</b> <span data-device-sim-value="sent"></span></p>
                <div class="device-sim__board" data-help="sim-board">
                    <h3>Problems with the board itself</h3>
                    <p class="device-sim__hint">Turn one on to see the sensor appear under <a wire:navigate class="device-sim__link" href="{{ route('admin.sensor-nodes') }}">May go offline soon</a> on the Sensors page, or, for a loose wire, under Readings that look wrong after a few minutes. Turning it off fixes it.</p>
                    <div class="device-sim__problems">
                        @foreach(['drain' => ['battery-low', 'Battery draining', 'Loses about 3% a minute.'], 'weak' => ['wifi', 'Weak Wi-Fi', 'Signal around -88 dBm.'], 'patchy' => ['wifi-off', 'Patchy connection', 'Most heartbeats get lost.'], 'loose' => ['activity', 'Loose sensor wire', 'Some temperatures drop 12 °C for one reading.']] as $problem => [$icon, $label, $hint])
                            <button type="button" class="device-sim__problem" data-device-sim-problem="{{ $problem }}" aria-pressed="false" disabled><i data-lucide="{{ $icon }}"></i><span><strong>{{ $label }}</strong><small>{{ $hint }}</small></span></button>
                        @endforeach
                    </div>
                    <dl class="device-sim__board-values"><div><dt>Battery</dt><dd data-device-sim-value="battery">--</dd></div><div><dt>Wi-Fi</dt><dd data-device-sim-value="wifi">--</dd></div></dl>
                </div>
                <div class="apple-header-actions"><button type="button" class="apple-filter-button" data-device-sim-send disabled>Send a reading now</button><a wire:navigate class="apple-filter-button" href="{{ route('admin.alerts') }}">Open Alerts</a></div>
            </div>
            <h3 class="device-sim__log-title">What the board sent</h3>
            <ol class="device-sim__log" data-device-sim-log aria-live="polite"></ol>
            <p class="device-sim__hint">These are real readings and alerts, so the team is notified as for a real fire. Resolve the alerts on the Alerts page when you finish. The board keeps running while you open other pages, until you disconnect or reload.</p>
        </section>
    @endif
    <section class="apple-settings-card apple-simulator-card apple-simulator-danger"><div><h2>Clear old demo data</h2><p>Removes only data labelled <b>simulation</b>, from drills and the old demo mode. Readings from devices, including this simulator, are kept.</p></div><button class="apple-delete-button" wire:click="clearDemoData" wire:confirm="Clear all data labelled simulation?">Clear Demo Data</button></section>
</div>
