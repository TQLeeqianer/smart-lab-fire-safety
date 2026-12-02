<div class="apple-dashboard">
    <header class="apple-dashboard-masthead">
        <div class="apple-dashboard-heading">
            <h1>Home</h1>
            <p>What is happening right now across your buildings.</p>
        </div>
        @if(auth()->user()->hasPermission('report.export'))<a wire:navigate class="apple-primary-button" href="{{ route('admin.reports') }}">Open Reports</a>@endif
    </header>

    @php($canViewAlerts = auth()->user()->hasPermission('alert.view'))
    @php($firstAlert = $openAlerts->first())
    <section class="home-banner {{ $firstAlert ? 'is-danger' : 'is-success' }}" aria-live="polite">
        <span class="home-banner__icon"><i data-lucide="{{ $firstAlert ? 'siren' : 'shield-check' }}"></i><span>{{ $firstAlert ? 'Alarm' : 'All rooms' }}</span></span>
        <div>
            @if($firstAlert)
                <b class="home-banner__word" aria-hidden="true">{{ match (true) { str_contains($firstAlert->alert_type, 'Flame') => 'Fire', str_contains($firstAlert->alert_type, 'Smoke') => 'Smoke', str_contains($firstAlert->alert_type, 'Temperature') => 'Heat', str_contains($firstAlert->alert_type, 'Offline') => 'Offline', default => 'Alert' } }}.</b>
                <h2>{{ $firstAlert->alert_type }} in {{ $firstAlert->sensorNode?->area?->name ?? $firstAlert->sensorNode?->location ?? 'an unknown room' }}</h2>
                <p>{{ $openAlertCount }} open {{ str('alert')->plural($openAlertCount) }} &middot; started {{ $firstAlert->triggered_at->isFuture() ? $firstAlert->triggered_at->local()->format('d M, H:i') : $firstAlert->triggered_at->diffForHumans() }} &middot; {{ $firstAlert->alert_status === 'New' ? 'nobody has responded yet' : 'someone is responding' }}</p>
            @else
                <b class="home-banner__word" aria-hidden="true">Safe.</b>
                <h2>All clear</h2>
                <p>No open alerts. Last sensor reading {{ $lastReadingAt?->local()->format('d M, H:i') ?? 'not received yet' }}.</p>
            @endif
        </div>
        @if($firstAlert)
            {{-- Where the most serious alert is on the main line: told, someone responding, closed. --}}
            @php($homeSteps = app(\App\Services\AlertBriefing::class)->for($firstAlert, auth()->user())['steps'])
            @php($homeNext = collect($homeSteps)->search(fn (array $step) => ! $step['done']))
            <ol class="home-banner__track" aria-label="Response progress">
                @foreach($homeSteps as $step)
                    <li class="{{ $step['done'] ? 'is-done' : ($loop->index === $homeNext ? 'is-current' : '') }}"><b aria-hidden="true"></b><span>{{ $step['label'] }}</span><small>@if($step['at']){{ $loop->first ? $step['at']->local()->format('H:i:s') : '+'.\App\Services\IncidentReport::duration($firstAlert->triggered_at, $step['at']) }}@else{{ $step['done'] ? '--' : 'Waiting' }}@endif</small></li>
                @endforeach
            </ol>
        @endif
        @if($firstAlert && $canViewAlerts)<a wire:navigate class="home-banner__action" href="{{ route('admin.alerts', ['alert' => $firstAlert->id]) }}">Open alert</a>@endif
    </section>

    <div class="apple-dashboard-grid">
        <div class="apple-dashboard-primary">
            <section class="apple-kpi-grid" aria-label="Safety overview">
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-danger"><i data-lucide="triangle-alert"></i></span><b class="apple-kpi-trend is-danger">{{ $criticalAlertCount }} high priority</b></div><p>Open Alerts</p><strong>{{ $openAlertCount }}</strong></article>
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-primary"><i data-lucide="radio-tower"></i></span><b class="apple-kpi-trend is-success">{{ $sensorHealthTotal ? number_format(($sensorHealth['online'] / $sensorHealthTotal) * 100) : 0 }}% online</b></div><p>Sensors in use</p><strong>{{ $activeNodeCount }}</strong></article>
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-secondary"><i data-lucide="badge"></i></span><b class="apple-kpi-trend">Now</b></div><p>Personnel on Duty</p><strong>{{ $personnelOnDutyCount }}</strong></article>
            </section>

            <section class="apple-panel home-rooms" aria-label="Rooms">
                <header><h2>Rooms</h2>@if(auth()->user()->hasPermission('dashboard.view') || auth()->user()->hasPermission('settings.manage'))<a wire:navigate href="{{ route('admin.places') }}">All buildings</a>@endif</header>
                <div class="home-rooms__grid">
                    @forelse($rooms as $tile)
                        @php($url = $tile['alert'] && $canViewAlerts ? route('admin.alerts', ['alert' => $tile['alert']->id]) : ($roomLinks[$tile['room']->id] ?? null))
                        <{{ $url ? 'a' : 'div' }} @if($url) wire:navigate href="{{ $url }}" @endif class="home-room is-{{ $tile['state'] }}" wire:key="room-{{ $tile['room']->id }}">
                            <span class="home-room__dot" aria-hidden="true"></span>
                            <strong>{{ $tile['room']->name }}</strong>
                            <small>{{ $tile['room']->room_code ?: $tile['room']->code }}</small>
                            <em>{{ $tile['label'] }}@if($tile['state'] === 'success' && $tile['temperature'] !== null) &middot; {{ number_format($tile['temperature'], 1) }} °C @endif</em>
                        </{{ $url ? 'a' : 'div' }}>
                    @empty
                        <p class="apple-empty-state">No rooms yet.</p>
                    @endforelse
                </div>
            </section>

            <section class="apple-panel apple-alerts-panel" id="active-alerts">
                <header><h2>Active Alerts</h2>@if($canViewAlerts)<a wire:navigate href="{{ route('admin.alerts') }}">View All</a>@endif</header>
                <div class="apple-alert-list">
                    @forelse ($openAlerts->take(4) as $alert)
                        @php($severity = strtolower($alert->severity_level))
                        <article>
                            <div class="apple-alert-summary"><span class="apple-severity is-{{ in_array($severity, ['critical', 'high']) ? 'critical' : 'warning' }}">{{ ucfirst($alert->severity_level) }}</span><div><strong>{{ $alert->alert_type }} - {{ $alert->sensorNode?->location ?? 'Unknown location' }}</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->local()->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></div>
                            @if($canViewAlerts)<a wire:navigate class="apple-review-button" href="{{ route('admin.alerts', ['alert' => $alert->id]) }}">Review</a>@endif
                        </article>
                    @empty
                        <p class="apple-empty-state">No active alerts. The safety system is currently clear.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="apple-dashboard-aside">
            <section class="apple-panel home-duty">
                <h2>On duty now</h2>
                @forelse($onDuty as $shift)
                    @php($person = $shift->substitute ?? $shift->user)
                    <article>
                        <span class="home-duty__avatar" aria-hidden="true">{{ str($person?->full_name ?? '?')->substr(0, 1)->upper() }}</span>
                        <div><strong>{{ $person?->full_name ?? 'Unknown person' }}</strong><small>Until {{ substr((string) $shift->end_time, 0, 5) }}@if($shift->substitute) &middot; covering for {{ $shift->user?->full_name }}@endif</small></div>
                        @if($person?->phone_number)<a class="home-duty__call" href="tel:{{ preg_replace('/[^0-9+]/', '', $person->phone_number) }}" aria-label="Call {{ $person->full_name }}"><i data-lucide="phone"></i>Call</a>@endif
                    </article>
                @empty
                    <p class="apple-empty-state">Nobody is on duty right now.</p>
                    @if($alwaysNotified->isNotEmpty())<p class="duty-fallback">Telegram alerts still go to {{ $alwaysNotified->join(', ', ' and ') }}.</p>
                    @elseif($hasDefaultGroup)<p class="duty-fallback">Telegram alerts go to the default group in Settings until someone is on duty.</p>
                    @else<p class="duty-fallback is-danger">Nobody will get Telegram alerts. Put someone on the Duty roster or add a recipient in Notifications.</p>@endif
                @endforelse
                @if(auth()->user()->hasPermission('roster.manage'))<a wire:navigate class="home-panel-link" href="{{ route('admin.duty-roster') }}">Duty roster</a>@endif
            </section>
            @if($attention)
                <section class="apple-panel home-attention">
                    <h2>Needs your attention</h2>
                    @foreach($attention as $item)
                        <a wire:navigate class="is-{{ $item['tone'] }}" href="{{ $item['url'] }}"><i data-lucide="{{ $item['icon'] }}"></i><span>{{ $item['text'] }}</span><i data-lucide="chevron-right" aria-hidden="true"></i></a>
                    @endforeach
                </section>
            @endif
            @php($ew = $earlyWarning)
            <section class="apple-panel home-early-warning" aria-labelledby="home-early-warning-heading">
                <h2 id="home-early-warning-heading">Early warning this month</h2>
                @if($ew['fireAlerts'] || $ew['settledWarnings'])
                    <p class="home-early-warning__figure"><strong>{{ \App\Services\EarlyWarningImpact::duration($ew['averageLeadSeconds']) }}</strong><span>average head start before the alarm</span></p>
                    <ul>
                        <li><b>{{ $ew['warnedAlerts'] }} of {{ $ew['fireAlerts'] }}</b> fire {{ str('alert')->plural($ew['fireAlerts']) }} had a warning first</li>
                        <li><b>{{ $ew['settledWarnings'] }}</b> {{ str('warning')->plural($ew['settledWarnings']) }} settled before the alarm</li>
                        <li><b>RM {{ number_format($ew['equipmentValue']) }}</b> of equipment in those rooms</li>
                    </ul>
                @else
                    <p class="apple-empty-state">No fire alerts or warnings this month.</p>
                @endif
                @if(auth()->user()->hasPermission('report.export'))<a wire:navigate class="home-panel-link" href="{{ route('admin.reports') }}">Reports</a>@endif
            </section>
            <section class="apple-panel apple-network-panel">
                <h2>Sensor Network Health</h2>
                <p class="apple-empty-state">{{ $sensorHealth['online'] }} of {{ $sensorHealthTotal }} {{ str('sensor')->plural($sensorHealthTotal) }} in use {{ $sensorHealth['online'] === 1 ? 'is' : 'are' }} online now.</p>
                <p class="home-panel-note">Last sensor reading: {{ $lastReadingAt?->local()->format('d M, H:i') ?? 'No readings yet' }}</p>
            </section>
            <section class="apple-panel apple-activity-panel">
                <h2>Recent Activity</h2>
                <div class="apple-timeline">
                    @forelse ($recentAlerts as $alert)
                        <article><span class="{{ in_array(strtolower($alert->severity_level), ['critical', 'high']) ? 'is-danger' : '' }}"></span><div><strong>{{ $alert->alert_type }} recorded</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->local()->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></article>
                    @empty
                        <p class="apple-empty-state">No recent safety activity.</p>
                    @endforelse
                </div>
            </section>
        </aside>
    </div>
</div>
