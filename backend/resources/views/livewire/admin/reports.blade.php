<div class="apple-reports-page">
    <header class="apple-page-header">
        <div><h1>Reports</h1><p>Analytical overview of facility safety metrics and sensor data. Demo and drill alerts are not counted.</p></div>
        <div class="apple-header-actions"><a class="apple-filter-button" href="{{ route('admin.reports.export.pdf', $exportParameters) }}"><i data-lucide="download"></i>Export PDF</a><a class="apple-filter-button" href="{{ route('admin.reports.export.excel', $exportParameters) }}"><i data-lucide="sheet"></i>Readings CSV</a><a class="apple-primary-button" href="{{ route('admin.reports.export.alerts', $exportParameters) }}"><i data-lucide="sheet"></i>Alerts CSV</a></div>
    </header>
    <x-admin.section-tabs label="Reports sections" :tabs="\App\Support\AdminNavigation::subTabs('Reports', auth()->user(), request())" />
    <section class="apple-table-controls admin-toolbar">
        <label class="admin-date-field">Start date<input type="date" wire:model="startDate">@error('startDate')<small>{{ $message }}</small>@enderror</label>
        <label class="admin-date-field">End date<input type="date" wire:model="endDate">@error('endDate')<small>{{ $message }}</small>@enderror</label>
        <label>Sensor node<select wire:model="nodeId"><option value="">All nodes</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach</select></label>
        <button class="apple-primary-button" type="button" wire:click="applyFilters"><i data-lucide="filter"></i>Apply</button>
        <button class="apple-filter-button" type="button" wire:click="resetFilters"><i data-lucide="rotate-ccw"></i>Reset</button>
    </section>
    <section class="apple-summary-grid apple-sensor-summary">
        <article><span class="is-danger"><i data-lucide="triangle-alert"></i></span><p>Total Alerts</p><strong>{{ $totalAlerts }}</strong></article>
        <article><span><i data-lucide="timer"></i></span><p>Open Alerts</p><strong>{{ $openAlerts }}</strong></article>
        <article><span><i data-lucide="radio-tower"></i></span><p>Registered Nodes</p><strong>{{ $nodeCount }}</strong></article>
    </section>
    @php($ew = $earlyWarning)
    <section class="early-warning" data-help="early-warning" aria-labelledby="early-warning-heading">
        <header><span><i data-lucide="hourglass"></i></span><div><h2 id="early-warning-heading">Early warning</h2><p>A warning comes when heat or smoke climbs fast while it is still below the alarm level, so the team can act before the alarm.</p></div></header>
        @if($ew['fireAlerts'] || $ew['settledWarnings'])
            @php($headStart = $ew['averageLeadSeconds'] ? ', on average <b>'.e(\App\Services\EarlyWarningImpact::duration($ew['averageLeadSeconds'])).'</b> earlier' : '')
            <p class="early-warning__story">
                @if($ew['fireAlerts'])<b>{{ $ew['warnedAlerts'] }} of {{ $ew['fireAlerts'] }}</b> fire {{ str('alert')->plural($ew['fireAlerts']) }} had a warning first{!! $headStart !!}.@endif
                @if($ew['settledWarnings'])<b>{{ $ew['settledWarnings'] }}</b> {{ str('warning')->plural($ew['settledWarnings']) }} settled before {{ $ew['settledWarnings'] === 1 ? 'it' : 'they' }} became an alarm.@endif
            </p>
            <dl class="early-warning__stats">
                <div><dt>Warned first</dt><dd>{{ $ew['fireAlerts'] ? round($ew['warnedAlerts'] / $ew['fireAlerts'] * 100).'%' : '--' }}</dd><small>{{ $ew['warnedAlerts'] }} of {{ $ew['fireAlerts'] }} fire {{ str('alert')->plural($ew['fireAlerts']) }}</small></div>
                <div><dt>Average head start</dt><dd>{{ \App\Services\EarlyWarningImpact::duration($ew['averageLeadSeconds']) }}</dd><small>Longest {{ \App\Services\EarlyWarningImpact::duration($ew['longestLeadSeconds']) }}</small></div>
                <div><dt>Settled before alarm</dt><dd>{{ $ew['settledWarnings'] }}</dd><small>Readings went back to normal</small></div>
                <div><dt>Equipment in those rooms</dt><dd>RM {{ number_format($ew['equipmentValue']) }}</dd><small>{{ $ew['equipmentCount'] }} {{ str('item')->plural($ew['equipmentCount']) }} in rooms warned early</small></div>
            </dl>
        @else
            <p class="apple-empty-state">No fire alerts or warnings from sensors in this period.</p>
        @endif
    </section>
    @include('livewire.admin.partials.alert-analytics')
    @include('livewire.admin.partials.response-times')
    <section class="apple-report-grid">
        <article><h2>Alert Severity Breakdown</h2><div class="apple-report-legend">@forelse($severityCounts as $severity => $count)<b>{{ ucfirst($severity) }} <span>{{ $count }} alert(s)</span></b>@empty<p class="apple-empty-state">No alert records available.</p>@endforelse</div></article>
        <article data-help="report-export"><h2>Export Data</h2><p class="apple-empty-state">Exports use the selected date range (Malaysia time) and sensor node. Alerts CSV lists alert records; Readings CSV lists raw sensor readings.</p></article>
    </section>
</div>
