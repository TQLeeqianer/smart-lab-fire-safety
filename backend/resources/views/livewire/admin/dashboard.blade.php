<div class="apple-dashboard mc-home">
    <header class="apple-dashboard-masthead">
        <div class="apple-dashboard-heading">
            <h1>Home</h1>
            <p>What is happening right now across your buildings.</p>
        </div>
        @if(auth()->user()->hasPermission('report.export'))<a wire:navigate class="mc-pill" href="{{ route('admin.reports') }}"><i data-lucide="chart-no-axes-column"></i>Open Reports</a>@endif
    </header>

    @php($canViewAlerts = auth()->user()->hasPermission('alert.view'))
    @php($firstAlert = $openAlerts->first())
    @php($alarmWord = $firstAlert ? match (true) { str_contains($firstAlert->alert_type, 'Flame') => 'Fire', str_contains($firstAlert->alert_type, 'Smoke') => 'Smoke', str_contains($firstAlert->alert_type, 'Temperature') => 'Heat', str_contains($firstAlert->alert_type, 'Offline') => 'Offline', default => 'Alert' } : null)
    @if($firstAlert)
        {{-- An alarm takes the whole width: what, where, and how far the response has got. --}}
        <section class="home-banner is-danger" aria-live="polite">
            <span class="home-banner__icon"><i data-lucide="siren"></i><span>Alarm</span></span>
            <div>
                <b class="home-banner__word" aria-hidden="true">{{ $alarmWord }}.</b>
                <h2>{{ $firstAlert->alert_type }} in {{ $firstAlert->sensorNode?->area?->name ?? $firstAlert->sensorNode?->location ?? 'an unknown room' }}</h2>
                <p>{{ $openAlertCount }} open {{ str('alert')->plural($openAlertCount) }} &middot; started {{ $firstAlert->triggered_at->isFuture() ? $firstAlert->triggered_at->local()->format('d M, H:i') : $firstAlert->triggered_at->diffForHumans() }} &middot; {{ $firstAlert->alert_status === 'New' ? 'nobody has responded yet' : 'someone is responding' }}</p>
            </div>
            {{-- Where the most serious alert is on the main line: told, someone responding, closed. --}}
            @php($homeSteps = app(\App\Services\AlertBriefing::class)->for($firstAlert, auth()->user())['steps'])
            @php($homeNext = collect($homeSteps)->search(fn (array $step) => ! $step['done']))
            <ol class="home-banner__track" aria-label="Response progress">
                @foreach($homeSteps as $step)
                    <li class="{{ $step['done'] ? 'is-done' : ($loop->index === $homeNext ? 'is-current' : '') }}"><b aria-hidden="true"></b><span>{{ $step['label'] }}</span><small>@if($step['at']){{ $loop->first ? $step['at']->local()->format('H:i:s') : '+'.\App\Services\IncidentReport::duration($firstAlert->triggered_at, $step['at']) }}@else{{ $step['done'] ? '--' : 'Waiting' }}@endif</small></li>
                @endforeach
            </ol>
            @if($canViewAlerts)<a wire:navigate class="home-banner__action" href="{{ route('admin.alerts', ['alert' => $firstAlert->id]) }}">Open alert</a>@endif
        </section>
    @endif

    {{-- A lecturer opens the app to their own week first, then open alerts and who is on duty. --}}
    @if($teaches)<livewire:admin.my-week key="my-week" />@endif

    @php($week = $activity->slice(-7)->values())
    @php($weekPeak = max(1, $week->max(fn (array $day) => $day['fire'] + $day['warning'] + $day['offline'])))
    @php($watchedRooms = $rooms->where('watched', true)->count())
    @php($onlinePercent = $sensorHealthTotal ? (int) round(($sensorHealth['online'] / $sensorHealthTotal) * 100) : 0)
    @unless($lecturerHome)
    <section class="mc-kpis apple-kpi-grid" aria-label="Safety overview">
        <article class="apple-kpi-card mc-kpi is-paper">
            <header><span class="mc-kpi__icon"><i data-lucide="triangle-alert"></i></span><p>Open Alerts</p></header>
            <strong>{{ $openAlertCount }}</strong>
            <footer>
                <small @class(['is-danger' => $criticalAlertCount > 0])>{{ $criticalAlertCount }} high priority</small>
                {{-- Alerts raised on each of the last 7 days. --}}
                <span class="mc-spark" aria-hidden="true">@foreach($week as $day)@php($count = $day['fire'] + $day['warning'] + $day['offline'])<i @class(['is-fire' => $day['fire'] > 0]) style="height: {{ $count ? max(18, (int) round($count / $weekPeak * 100)) : 8 }}%"></i>@endforeach</span>
            </footer>
        </article>
        <article class="apple-kpi-card mc-kpi">
            <header><span class="mc-kpi__icon"><i data-lucide="radio-tower"></i></span><p>Sensors in use</p></header>
            <strong>{{ $activeNodeCount }}</strong>
            <footer>
                <small @class(['is-ok' => $onlinePercent === 100, 'is-warning' => $onlinePercent < 100])>{{ $onlinePercent }}% online</small>
                <span class="mc-segments" aria-hidden="true">@for($i = 0; $i < $sensorHealth['online']; $i++)<i class="is-online"></i>@endfor @for($i = 0; $i < $sensorHealth['maintenance']; $i++)<i class="is-maintenance"></i>@endfor @for($i = 0; $i < $sensorHealth['offline']; $i++)<i class="is-offline"></i>@endfor</span>
            </footer>
        </article>
        <article class="apple-kpi-card mc-kpi">
            <header><span class="mc-kpi__icon"><i data-lucide="users-round"></i></span><p>Personnel on Duty</p></header>
            <strong>{{ $personnelOnDutyCount }}</strong>
            <footer><small>{{ $onDuty->isEmpty() ? 'Nobody on shift now' : $onDuty->map(fn ($shift) => str(($shift->substitute ?? $shift->user)?->full_name ?? '?')->before(' '))->join(', ') }}</small></footer>
        </article>
        {{-- The one coloured tile: is every room safe, with one square for each room. A room whose sensor is offline or
             has never reported cannot be called safe, so the tile says Unknown instead of Safe. --}}
        @php($blindRooms = $rooms->where('state', 'warning')->count())
        @php($tile = $firstAlert ? 'danger' : ($blindRooms > 0 || $watchedRooms === 0 ? 'unknown' : 'safe'))
        <article class="mc-kpi mc-status is-{{ $tile }}" aria-live="polite">
            <header><span class="mc-kpi__icon"><i data-lucide="{{ ['danger' => 'siren', 'unknown' => 'wifi-off', 'safe' => 'shield-check'][$tile] }}"></i></span><p>All rooms</p></header>
            <strong @if($tile === 'unknown') title="A sensor is offline or has never reported, so no alarm does not mean safe."@endif>{{ ['danger' => $alarmWord, 'unknown' => 'Unknown', 'safe' => 'Safe'][$tile] }}.</strong>
            <footer>
                <small>{{ match ($tile) { 'danger' => $openAlertCount.' open '.str('alert')->plural($openAlertCount), 'unknown' => $watchedRooms === 0 ? 'No room has a working sensor' : $blindRooms.' '.str('room')->plural($blindRooms).' not reporting', default => 'All clear' } }}</small>
                <span class="mc-roomdots" role="img" aria-label="{{ $rooms->count() }} rooms: {{ $rooms->countBy('state')->map(fn ($count, $state) => $count.' '.['success' => 'clear', 'warning' => 'sensor offline', 'danger' => 'alarm', 'muted' => 'not watched'][$state])->join(', ') }}">@foreach($rooms as $tile)<i class="is-{{ $tile['state'] }}" title="{{ $tile['room']->name }}: {{ $tile['label'] }}"></i>@endforeach</span>
            </footer>
        </article>
        <article class="apple-kpi-card mc-kpi">
            <header><span class="mc-kpi__icon"><i data-lucide="scan-line"></i></span><p>Rooms watched</p></header>
            <strong>{{ $watchedRooms }}<span>/ {{ $rooms->count() }}</span></strong>
            <footer>
                <small>{{ $rooms->count() - $watchedRooms === 0 ? 'Every room has a sensor' : ($rooms->count() - $watchedRooms).' not watched' }}</small>
                <span class="mc-meter" aria-hidden="true"><i style="width: {{ $rooms->count() ? round($watchedRooms / $rooms->count() * 100) : 0 }}%"></i></span>
            </footer>
        </article>
    </section>
    @endunless

    @if($threeD['room'])
        @php($r3 = $threeD['room'])
        <section class="apple-panel mc-card home-3d {{ $threeD['burning']->contains($r3->id) ? 'is-danger' : '' }}" aria-labelledby="home-3d-heading" data-help="home-3d">
            <header class="home-3d__head">
                <div><h2 id="home-3d-heading">{{ $r3->name }} in 3D</h2><p>{{ $threeD['buildings'][$r3->building_id] ?? '' }}@if($threeD['burning']->contains($r3->id)) &middot; <b>open alert in this room</b>@endif</p></div>
                <a wire:navigate class="mc-pill" href="{{ route('admin.buildings.rooms.twin-3d', ['building' => $r3->building_id, 'room' => $r3->id]) }}"><i data-lucide="maximize-2"></i>Full screen</a>
            </header>
            @if($threeD['rooms']->count() > 1)
                <nav class="home-3d__rooms" aria-label="Choose a room to show in 3D">
                    @foreach($threeD['rooms'] as $choice)
                        <button type="button" wire:key="r3d-{{ $choice->id }}" wire:click="showRoomIn3d({{ $choice->id }})" aria-pressed="{{ $choice->id === $r3->id ? 'true' : 'false' }}" class="{{ $threeD['burning']->contains($choice->id) ? 'is-danger' : '' }}">@if($threeD['burning']->contains($choice->id))<i data-lucide="flame"></i>@endif{{ $choice->name }}@if($threeD['buildings']->count() > 1)<small>{{ $threeD['buildings'][$choice->building_id] ?? '' }}</small>@endif</button>
                    @endforeach
                </nav>
            @endif
            {{-- Reloads only when the room or its alarm changes, not on every dashboard refresh. --}}
            <div class="home-3d__frame" wire:ignore wire:key="home-3d-{{ $r3->id }}-{{ $threeD['burning']->contains($r3->id) ? 'fire' : 'calm' }}">
                <iframe src="{{ $threeD['url'] }}" title="{{ $r3->name }} in 3D" loading="lazy"></iframe>
            </div>
        </section>
    @endif

    @unless($lecturerHome)
    <div class="mc-row mc-row--charts">
        @php($readingPeak = max(1, $activity->max('readings')))
        @php($readingTotal = $activity->sum('readings'))
        @php($alertTotal = $activity->sum(fn (array $day) => $day['fire'] + $day['warning'] + $day['offline']))
        <section class="apple-panel mc-card mc-activity" aria-labelledby="mc-activity-heading">
            <header class="mc-card__head">
                <span class="mc-card__icon"><i data-lucide="activity"></i></span>
                <div><h2 id="mc-activity-heading">Sensor activity</h2><p>Readings received each day for the last 14 days. A gap means the sensors were not reporting.</p></div>
                <dl class="mc-card__figures"><div><dt>Readings</dt><dd>{{ number_format($readingTotal) }}</dd></div><div><dt>Alerts</dt><dd>{{ $alertTotal }}</dd></div></dl>
            </header>
            {{-- Drawn on the server: bars for readings, a mark above any day that raised an alert. --}}
            <svg class="mc-chart" viewBox="0 0 560 190" role="img" aria-label="Sensor readings per day, last 14 days: {{ $activity->map(fn (array $day) => $day['day']->format('j M').' '.$day['readings'])->join(', ') }}">
                @foreach([0, 0.5, 1] as $line)
                    <line class="mc-chart__grid" x1="0" x2="520" y1="{{ 150 - $line * 128 }}" y2="{{ 150 - $line * 128 }}"/>
                    <text class="mc-chart__axis" x="556" y="{{ 154 - $line * 128 }}" text-anchor="end">{{ $line ? number_format($readingPeak * $line) : 0 }}</text>
                @endforeach
                @foreach($activity as $i => $day)
                    @php($x = 8 + $i * 36.6)
                    @php($height = $day['readings'] ? max(4, $day['readings'] / $readingPeak * 128) : 2)
                    <rect @class(['mc-chart__bar', 'is-empty' => ! $day['readings'], 'is-today' => $loop->last]) x="{{ $x }}" y="{{ 150 - $height }}" width="22" height="{{ $height }}" rx="{{ $day['readings'] ? 5 : 1 }}"><title>{{ $day['day']->format('D j M') }}: {{ number_format($day['readings']) }} readings</title></rect>
                    @if($day['fire'] + $day['warning'] + $day['offline'] > 0)
                        <circle class="mc-chart__alert is-{{ $day['fire'] ? 'fire' : ($day['warning'] ? 'warning' : 'offline') }}" cx="{{ $x + 11 }}" cy="{{ 150 - $height - 12 }}" r="5"><title>{{ $day['day']->format('j M') }}: {{ collect(['fire' => 'fire', 'warning' => 'warning', 'offline' => 'offline'])->filter(fn ($label, $kind) => $day[$kind] > 0)->map(fn ($label, $kind) => $day[$kind].' '.$label)->join(', ') }}</title></circle>
                    @endif
                    @if($i % 2 === 1 || $loop->last)<text class="mc-chart__axis" x="{{ $x + 11 }}" y="176" text-anchor="middle">{{ $loop->last ? 'Today' : $day['day']->format('j M') }}</text>@endif
                @endforeach
            </svg>
            <p class="mc-legend"><span class="is-bar">Readings</span><span class="is-fire">Fire alert</span><span class="is-warning">Early warning</span><span class="is-offline">Sensor offline</span></p>
        </section>

        <section class="apple-panel apple-network-panel mc-card" aria-labelledby="mc-network-heading">
            <header class="mc-card__head">
                <span class="mc-card__icon"><i data-lucide="radio-tower"></i></span>
                <div><h2 id="mc-network-heading">Sensor Network Health</h2><p>Sensors in use, right now</p></div>
            </header>
            @php($ring = 2 * M_PI * 46)
            @php($offset = 0)
            <div class="mc-donut">
                <svg viewBox="0 0 120 120" role="img" aria-label="{{ $sensorHealth['online'] }} online, {{ $sensorHealth['maintenance'] }} need a look, {{ $sensorHealth['offline'] }} offline">
                    <circle class="mc-donut__track" cx="60" cy="60" r="46"/>
                    @foreach(['online' => 'is-online', 'maintenance' => 'is-maintenance', 'offline' => 'is-offline'] as $state => $class)
                        @if($sensorHealthTotal && $sensorHealth[$state])
                            @php($length = $sensorHealth[$state] / $sensorHealthTotal * $ring)
                            <circle class="mc-donut__part {{ $class }}" cx="60" cy="60" r="46" stroke-dasharray="{{ max(0, $length - ($sensorHealth[$state] === $sensorHealthTotal ? 0 : 3)) }} {{ $ring }}" stroke-dashoffset="{{ -$offset }}"/>
                            @php($offset += $length)
                        @endif
                    @endforeach
                    <text class="mc-donut__value" x="60" y="62" text-anchor="middle">{{ $sensorHealthTotal }}</text>
                    <text class="mc-donut__label" x="60" y="80" text-anchor="middle">in use</text>
                </svg>
                <ul>
                    <li class="is-online"><span>Online</span><b>{{ $sensorHealth['online'] }}</b></li>
                    <li class="is-maintenance"><span>Needs a look</span><b>{{ $sensorHealth['maintenance'] }}</b></li>
                    <li class="is-offline"><span>Offline</span><b>{{ $sensorHealth['offline'] }}</b></li>
                </ul>
            </div>
            <p class="apple-empty-state">{{ $sensorHealth['online'] }} of {{ $sensorHealthTotal }} {{ str('sensor')->plural($sensorHealthTotal) }} in use {{ $sensorHealth['online'] === 1 ? 'is' : 'are' }} online now.</p>
            <p class="home-panel-note">Last sensor reading: {{ $lastReadingAt?->local()->format('d M, H:i') ?? 'No readings yet' }}</p>
        </section>

        @php($temperatureRooms = $rooms->where('watched', true)->sortByDesc(fn (array $tile) => $tile['temperature'] !== null && $tile['threshold'] ? $tile['temperature'] / $tile['threshold'] : -1)->take(6))
        <section class="apple-panel mc-card mc-temps" aria-labelledby="mc-temps-heading">
            <header class="mc-card__head">
                <span class="mc-card__icon"><i data-lucide="thermometer"></i></span>
                <div><h2 id="mc-temps-heading">Room temperatures</h2><p>Latest reading against each room's alarm level</p></div>
            </header>
            <ul>
                @forelse($temperatureRooms as $tile)
                    @php($share = $tile['temperature'] !== null && $tile['threshold'] ? min(1, $tile['temperature'] / $tile['threshold']) : 0)
                    @php($tone = $tile['state'] === 'danger' ? 'danger' : ($tile['offline'] ? 'muted' : ($share >= .9 ? 'danger' : ($share >= .7 ? 'warning' : 'ok'))))
                    <li class="is-{{ $tone }}">
                        <span>{{ $tile['room']->name }}</span>
                        <span class="mc-bar" aria-hidden="true"><span style="width: {{ round($share * 100) }}%"></span></span>
                        <b>@if($tile['temperature'] !== null){{ number_format($tile['temperature'], 1) }}°@else--@endif<small>{{ $tile['offline'] ? 'offline' : ($tile['threshold'] ? 'of '.number_format($tile['threshold']).'°' : '') }}</small></b>
                    </li>
                @empty
                    <li class="apple-empty-state">No room has a sensor yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
    @endunless

    <div class="mc-row {{ $lecturerHome ? '' : 'mc-row--work' }}">
        <div class="mc-stack">
            <section class="apple-panel apple-alerts-panel mc-card" id="active-alerts">
                <header><h2>Active Alerts</h2>@if($canViewAlerts)<a wire:navigate href="{{ route('admin.alerts') }}">View All</a>@endif</header>
                <div class="apple-alert-list">
                    @forelse ($openAlerts->take(4) as $alert)
                        @php($severity = strtolower($alert->severity_level))
                        <article @class(['is-first' => $loop->first])>
                            <div class="apple-alert-summary"><span class="apple-severity is-{{ in_array($severity, ['critical', 'high']) ? 'critical' : 'warning' }}">{{ ucfirst($alert->severity_level) }}</span><div><strong>{{ $alert->alert_type }} - {{ $alert->sensorNode?->location ?? 'Unknown location' }}</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->local()->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></div>
                            @if($canViewAlerts)<a wire:navigate class="apple-review-button" href="{{ route('admin.alerts', ['alert' => $alert->id]) }}">Review</a>@endif
                        </article>
                    @empty
                        <p class="apple-empty-state mc-empty"><i data-lucide="shield-check"></i>No active alerts. The safety system is currently clear.</p>
                    @endforelse
                </div>
            </section>
            @php($ew = $earlyWarning)
            @unless($lecturerHome)
            <section class="apple-panel home-early-warning mc-card" aria-labelledby="home-early-warning-heading">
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
            @endunless
        </div>

        @unless($lecturerHome)
        <section class="apple-panel home-rooms mc-card" aria-label="Rooms">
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
        @endunless

        <aside class="mc-stack">
            <section class="apple-panel home-duty mc-card">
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
            @if($attention && ! $lecturerHome)
                <section class="apple-panel home-attention mc-card">
                    <h2>Needs your attention</h2>
                    @foreach($attention as $item)
                        <a wire:navigate class="is-{{ $item['tone'] }}" href="{{ $item['url'] }}"><i data-lucide="{{ $item['icon'] }}"></i><span>{{ $item['text'] }}</span><i data-lucide="chevron-right" aria-hidden="true"></i></a>
                    @endforeach
                </section>
            @endif
        </aside>
    </div>

    @unless($lecturerHome)
    <section class="apple-panel apple-activity-panel mc-card mc-recent">
        <h2>Recent Activity</h2>
        <div class="apple-timeline">
            @forelse ($recentAlerts as $alert)
                <article><span class="{{ in_array(strtolower($alert->severity_level), ['critical', 'high']) ? 'is-danger' : '' }}"></span><div><strong>{{ $alert->alert_type }} recorded</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->local()->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></article>
            @empty
                <p class="apple-empty-state">No recent safety activity.</p>
            @endforelse
        </div>
    </section>
    @endunless
</div>
