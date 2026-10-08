<div class="apple-dashboard">
    <header class="apple-page-header">
        <div>
            <h1>System Dashboard</h1>
            <p>Overview of operations and facility status.</p>
        </div>
        @if(auth()->user()->hasPermission('report.export'))<a wire:navigate class="apple-primary-button" href="{{ route('admin.reports') }}">Open Reports</a>@endif
    </header>

    <div class="apple-dashboard-grid">
        <div class="apple-dashboard-primary">
            <section class="apple-integrity-card">
                <div class="apple-integrity-leading">
                    <span class="apple-integrity-icon"><i data-lucide="shield-check"></i></span>
                    <div><h2>Global System Integrity</h2><p>Status: {{ $openAlertCount ? 'Attention Required' : 'Secure / Normal' }}</p></div>
                </div>
                <div class="apple-last-checked"><span>Last sensor reading</span><strong>{{ $lastReadingAt?->format('d M, H:i') ?? 'No readings yet' }}</strong></div>
            </section>

            <section class="apple-kpi-grid" aria-label="Safety overview">
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-danger"><i data-lucide="triangle-alert"></i></span><b class="apple-kpi-trend is-danger">{{ $criticalAlertCount }} high priority</b></div><p>Open Alerts</p><strong>{{ $openAlertCount }}</strong></article>
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-primary"><i data-lucide="radio-tower"></i></span><b class="apple-kpi-trend is-success">{{ $sensorHealthTotal ? number_format(($sensorHealth['online'] / $sensorHealthTotal) * 100, 1) : 0 }}% Online</b></div><p>Active Sensors</p><strong>{{ $activeNodeCount }}</strong></article>
                <article class="apple-kpi-card"><div><span class="apple-kpi-icon is-secondary"><i data-lucide="badge"></i></span><b class="apple-kpi-trend">Today</b></div><p>Personnel on Duty</p><strong>{{ $personnelOnDutyCount }}</strong></article>
            </section>

            <section class="apple-panel apple-alerts-panel" id="active-alerts">
                <header><h2>Active Alerts</h2>@if(auth()->user()->hasPermission('alert.view'))<a wire:navigate href="{{ route('admin.alerts') }}">View All</a>@endif</header>
                <div class="apple-alert-list">
                    @forelse ($openAlerts->take(4) as $alert)
                        @php($severity = strtolower($alert->severity_level))
                        <article>
                            <div class="apple-alert-summary"><span class="apple-severity is-{{ in_array($severity, ['critical', 'high']) ? 'critical' : 'warning' }}">{{ ucfirst($alert->severity_level) }}</span><div><strong>{{ $alert->alert_type }} - {{ $alert->sensorNode?->location ?? 'Unknown location' }}</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></div>
                            @if(auth()->user()->hasPermission('alert.view'))<a wire:navigate class="apple-review-button" href="{{ route('admin.alerts') }}">Review</a>@endif
                        </article>
                    @empty
                        <p class="apple-empty-state">No active alerts. The safety system is currently clear.</p>
                    @endforelse
                </div>
            </section>
        </div>

        <aside class="apple-dashboard-aside">
            <section class="apple-panel apple-network-panel">
                <h2>Sensor Network Health</h2>
                <p class="apple-empty-state">{{ $sensorHealth['online'] }} of {{ $sensorHealthTotal }} sensor node(s) are currently online.</p>
            </section>
            <section class="apple-panel apple-activity-panel">
                <h2>Recent Activity</h2>
                <div class="apple-timeline">
                    @forelse ($recentAlerts as $alert)
                        <article><span class="{{ in_array(strtolower($alert->severity_level), ['critical', 'high']) ? 'is-danger' : '' }}"></span><div><strong>{{ $alert->alert_type }} recorded</strong><small>{{ $alert->sensorNode?->node_code ?? 'Unknown node' }} &bull; {{ $alert->triggered_at->isFuture() ? $alert->triggered_at->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></div></article>
                    @empty
                        <p class="apple-empty-state">No recent safety activity.</p>
                    @endforelse
                </div>
            </section>
        </aside>
    </div>
</div>
