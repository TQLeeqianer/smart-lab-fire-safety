<div class="apple-collection-page threshold-page">
    @php($fmt = fn ($value) => rtrim(rtrim(number_format((float) $value, 1), '0'), '.'))
    @php($seconds = fn (int $value) => $value >= 7200 ? round($value / 3600).' hours' : ($value >= 120 ? round($value / 60).' min' : $value.' s'))
    <header class="apple-page-header"><div><h1>Try thresholds</h1><p>Before changing when a sensor alerts, try new temperature and smoke levels against its past readings. You see how often it would have alerted, which false alarms it would have avoided and whether any real fire would have been missed or caught later. The flame sensor and early warnings are not affected.</p></div></header>

    @if($applied)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $applied }} The change is in the Activity log.</div>@endif

    @if($nodes->isEmpty())
        <p class="apple-empty-state">No sensors yet. Add one in All sensors.</p>
    @else
        <section class="apple-data-card threshold__controls" data-help="threshold-controls">
            <label class="apple-operations-field"><span>Sensor</span><select wire:model.live="nodeId">@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}@if($node->area) · {{ $node->area->name }}@endif</option>@endforeach</select></label>
            <label class="apple-operations-field"><span>Readings from the last</span><select wire:model.live="days">@foreach(\App\Services\ThresholdTrial::DAYS as $option)<option value="{{ $option }}">{{ $option }} days</option>@endforeach</select></label>
            <label class="apple-operations-field"><span>Temperature (°C)</span><input type="number" step="0.5" min="1" max="125" wire:model.live.debounce.500ms="temperature">@error('temperature')<small>{{ $message }}</small>@enderror</label>
            <label class="apple-operations-field"><span>Smoke</span><input type="number" step="10" min="0" max="4095" wire:model.live.debounce.500ms="smoke">@error('smoke')<small>{{ $message }}</small>@enderror</label>
            <div class="threshold__control-actions">
                <label class="threshold__check"><input type="checkbox" wire:model.live="simulated"> Include Device simulator readings</label>
                @if($changed)<button type="button" class="apple-filter-button" wire:click="backToCurrent">Back to current</button>@endif
                @if($result && ! $result['usesGlobal'])<button type="button" class="apple-filter-button" wire:click="useSystemWide" wire:confirm="Use the system-wide alarm levels for this sensor again?">Use system-wide levels</button>@endif
            </div>
        </section>

        @if($result)
            @php($s = $result['summary'])
            @if(! $result['enough'])
                <p class="threshold__note"><i data-lucide="circle-alert"></i>Only {{ number_format($result['readings']) }} {{ str('reading')->plural($result['readings']) }} from {{ $result['node']->node_code }} in the last {{ $result['days'] }} days, so the results below say little yet. They become useful once the board has been sending readings for a few days.@unless($result['simulated']) Until the ESP32 boards arrive, tick Include Device simulator readings to try it on simulated data.@endunless</p>
            @endif

            <section class="threshold__summary" aria-label="What these thresholds would have done" wire:loading.class="is-loading">
                <div class="apple-data-card threshold__tile">
                    <span>Alerts in {{ $result['days'] }} days</span>
                    <b>{{ $result['counts']['trial'] }}</b>
                    <small>{{ $changed ? 'now '.$result['counts']['current'] : 'with the current thresholds' }}@if($s['extra']) · {{ $s['extra'] }} new that did not happen before @endif</small>
                </div>
                <div class="apple-data-card threshold__tile {{ $s['falseAvoided'] ? 'is-good' : '' }}">
                    <span>False alarms avoided</span>
                    <b>{{ $s['falseAvoided'] }}<em> of {{ $s['falseTotal'] }}</em></b>
                    <small>{{ $s['falseTotal'] ? 'closed as False Alarm in this period' : 'no false alarms in this period' }}</small>
                </div>
                <div class="apple-data-card threshold__tile {{ $s['realMissed'] ? 'is-bad' : 'is-good' }}">
                    <span>Real fires missed</span>
                    <b>{{ $s['realMissed'] ?: 'None' }}</b>
                    <small>@if($s['realTotal']){{ $s['realTotal'] }} real temperature or smoke {{ str('alert')->plural($s['realTotal']) }}@if($s['realFlameOnly']) · {{ $s['realFlameOnly'] }} caught by the flame sensor only @endif @else no real temperature or smoke alerts to check against @endif</small>
                </div>
                <div class="apple-data-card threshold__tile {{ $s['realLater'] ? 'is-warn' : '' }}">
                    <span>Real fires caught later</span>
                    <b>{{ $s['realLater'] ?: 'None' }}</b>
                    <small>{{ $s['realLater'] ? 'up to '.$seconds($s['realLaterMax']).' later than they were' : 'every real alert as early as before' }}</small>
                </div>
            </section>

            @if($result['recommend'])
                <section class="apple-data-card threshold__recommend" data-help="threshold-recommend">
                    <header class="apple-inventory-heading"><div><h2>Suggested for {{ $result['node']->node_code }}</h2><p>{{ $result['recommend']['changed'] ? $fmt($result['recommend']['temperature']).' °C and smoke '.$result['recommend']['smoke'].'.' : 'Keep the current thresholds.' }}</p></div>
                        @if($result['recommend']['changed'] && ($result['trial']['temperature'] != $result['recommend']['temperature'] || $result['trial']['smoke'] != $result['recommend']['smoke']))<button type="button" class="apple-filter-button" wire:click="useRecommended">Try these</button>@endif
                    </header>
                    <ul>@foreach($result['recommend']['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                </section>
            @endif

            <section class="apple-panel threshold__charts">
                <x-admin.history-chart :chart="$charts['temperature']" title="Temperature, highest in each {{ $seconds($result['bucketSeconds']) }}" kind="temperature" />
                <x-admin.history-chart :chart="$charts['smoke']" title="Smoke, highest in each {{ $seconds($result['bucketSeconds']) }}" kind="smoke" />
                <p class="sensor-history__legend"><span><i class="history-chart__key is-danger"></i>Real or open alert</span><span><i class="history-chart__key is-muted"></i>False alarm</span><span><i class="history-chart__key is-flame"></i>Flame seen</span></p>
            </section>

            <section class="apple-data-card threshold__alerts" data-help="threshold-alerts">
                <header class="apple-inventory-heading"><div><h2>Past alerts with these thresholds</h2><p>Temperature, smoke and flame alerts from {{ $result['node']->node_code }} in the last {{ $result['days'] }} days.</p></div></header>
                @php($shown = $result['alerts']->filter(fn (array $item) => $item['checked'] || $item['alert']->alert_type === 'Flame Detected'))
                @php($unchecked = $result['alerts']->diffKeys($shown))
                @if($result['alerts']->isEmpty())
                    <p class="apple-empty-state">No alerts from this sensor in this period.</p>
                @else
                    @if($shown->isNotEmpty())@include('livewire.admin.partials.threshold-alerts', ['items' => $shown])@endif
                    @if($unchecked->isNotEmpty())
                        <details class="threshold__unchecked">
                            <summary>{{ $unchecked->count() }} {{ str('alert')->plural($unchecked->count()) }} that cannot be checked</summary>
                            <p>The readings around {{ $unchecked->count() === 1 ? 'it' : 'them' }} never reach the current thresholds, so the thresholds were different then or readings are missing. {{ $unchecked->count() === 1 ? 'It is' : 'They are' }} left out of the counts above.</p>
                            @include('livewire.admin.partials.threshold-alerts', ['items' => $unchecked])
                        </details>
                    @endif
                @endif
            </section>

            @if($changed)
                <section class="apple-data-card threshold__apply">
                    <div>
                        <b>Use {{ $fmt($result['trial']['temperature']) }} °C and smoke {{ $result['trial']['smoke'] }} for {{ $result['node']->node_code }}?</b>
                        <small>@if($result['usesGlobal'])This sensor uses the system-wide levels now; it will get its own. @endif The change is recorded in the Activity log and can be changed back in All sensors.</small>
                    </div>
                    <button type="button" class="{{ $s['realMissed'] ? 'apple-filter-button' : 'apple-primary-button' }}" wire:click="apply" wire:confirm="{{ $s['realMissed'] ? 'These thresholds would have missed a real fire. Use them anyway?' : 'Change the thresholds for '.$result['node']->node_code.'?' }}"><i data-lucide="check"></i>Use these thresholds</button>
                </section>
            @endif

            <p class="room-risk__note">{{ number_format($result['readings']) }} {{ $result['simulated'] ? str('reading')->plural($result['readings']).', including simulated ones' : 'device '.str('reading')->plural($result['readings']) }}@if($result['from']) from {{ $result['from']->local()->format('j M') }} to {{ $result['to']->local()->format('j M') }}@endif. Readings above a threshold less than {{ \App\Services\ThresholdTrial::GAP_MINUTES }} minutes apart count as one alert. An alert that is not closed yet counts as real.</p>
        @endif
    @endif
</div>
