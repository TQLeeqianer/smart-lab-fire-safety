<div class="apple-collection-page demo-page" @if($done > 0 && ! $finished && $pace > 0 && ! $paused) wire:poll.1s="tick" @endif>
    @php($keys = array_keys($steps))
    @php($current = $done > 0 ? $keys[$done - 1] : null)
    @php($Duration = \App\Services\IncidentReport::class)
    <header class="apple-page-header">
        <div><h1>Demo mode</h1><p>Plays a whole fire on one sensor, from the first warning to closing the alert, for a presentation or training. Everything is marked as practice: it never counts in reports, and no Telegram or phone messages go out.</p></div>
    </header>
    @if($message)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $message }}</div>@endif
    <label class="demo__presentation" data-help="demo-presentation">
        <input type="checkbox" wire:model.live="presentation">
        <span><b>Presentation mode</b>Phones get an "I am at the assembly point (demo)" button during any alarm, real sensor or demo, so "I am safe" can be shown indoors. Without it, "I am safe" needs the phone to be outside.</span>
    </label>

    @if($done === 0)
        <section class="apple-data-card demo__setup" data-help="demo-start">
            <header class="apple-inventory-heading"><div><h2>Before you start</h2><p>Pick the room to set on fire and how fast the steps move on.</p></div></header>
            <div class="demo__setup-body">
                <div class="demo__fields">
                    <label class="apple-operations-field"><span>Sensor and room</span><select wire:model.live="nodeId">@foreach($nodes as $item)<option value="{{ $item->id }}">{{ $item->node_code }} &middot; {{ $item->area?->name }}@if($name = $buildings[$item->area?->building_id] ?? null) ({{ $name }})@endif</option>@endforeach</select></label>
                    <label class="apple-operations-field"><span>Next step</span><select wire:model.live="pace">@foreach(\App\Livewire\Admin\DemoMode::PACES as $seconds => $label)<option value="{{ $seconds }}">{{ $label }}</option>@endforeach</select></label>
                </div>
                @if($lobbyUrl)
                    <p class="demo__tip"><i data-lucide="monitor"></i><span>For the full effect, open the <a href="{{ $lobbyUrl }}" target="_blank" rel="noopener">lobby screen</a> on a second screen or tab first. It turns red during the fire and shows which exits to use.</span></p>
                @endif
                @if($node && ! $hasPoint)
                    <p class="demo__tip is-warn"><i data-lucide="triangle-alert"></i><span>This building has no assembly point, so the roll call step will be skipped. Set one on the @if($node->area?->building_id)<a wire:navigate href="{{ route('admin.buildings.twin', $node->area->building_id) }}#assembly">building page</a>@else building page @endif.</span></p>
                @endif
                @if($blocker)<p class="apple-form-error" role="alert">{{ $blocker }}</p>@endif
                @error('start')<p class="apple-form-error" role="alert">{{ $message }}</p>@enderror
                <button type="button" class="apple-primary-button demo__go" wire:click="start" @disabled($blocker) wire:loading.attr="disabled"><i data-lucide="play"></i>Start demo</button>
            </div>
        </section>
    @endif

    <div class="demo">
        <section class="apple-data-card demo__script" data-help="demo-steps">
            <header class="apple-inventory-heading demo__bar">
                <div><h2>{{ $finished ? 'Demo finished' : ($done ? 'Step '.$done.' of '.count($steps) : 'The steps') }}</h2>
                    <p aria-live="polite">@if($finished)All six steps ran.@elseif($done === 0)Six steps, about {{ $pace ? (count($steps) - 1) * $pace : 'a minute or two' }}{{ $pace ? ' seconds' : '' }} in all.@elseif($paused)Paused.@elseif($secondsLeft !== null)Next step in {{ $secondsLeft }} s.@else Click Next step when you are ready.@endif</p>
                </div>
                @if($done > 0 && ! $finished)
                    <div class="demo__controls">
                        <label class="demo__pace"><span class="sr-only">Next step</span><select wire:model.live="pace">@foreach(\App\Livewire\Admin\DemoMode::PACES as $seconds => $label)<option value="{{ $seconds }}">{{ $label }}</option>@endforeach</select></label>
                        @if($pace > 0)
                            @if($paused)<button type="button" class="apple-filter-button" wire:click="resume"><i data-lucide="play"></i>Resume</button>
                            @else<button type="button" class="apple-filter-button" wire:click="pause"><i data-lucide="pause"></i>Pause</button>@endif
                        @endif
                        <button type="button" class="apple-primary-button" wire:click="next" wire:loading.attr="disabled"><i data-lucide="skip-forward"></i>Next step</button>
                    </div>
                @endif
            </header>
            <ol class="demo__steps">
                @foreach($steps as $key => $step)
                    @php($state = $key === $current && ! $finished ? 'now' : (isset($times[$key]) ? 'done' : 'next'))
                    <li class="demo__step is-{{ $state }}" wire:key="demo-step-{{ $key }}" @if($state === 'now') aria-current="step" @endif>
                        <span class="demo__dot" aria-hidden="true">@if($state === 'done')<i data-lucide="check"></i>@else{{ $loop->iteration }}@endif</span>
                        <div>
                            <h3>{{ $step['title'] }} @if(isset($times[$key]))<small>{{ \Illuminate\Support\Carbon::parse($times[$key])->local()->format('H:i:s') }}</small>@endif</h3>
                            @if($key === $current)<p class="demo__say"><b>What to say:</b> {{ $step['say'] }}</p>@endif
                            @if(isset($notes[$key]) && isset($times[$key]))<p class="demo__note">{{ $notes[$key] }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        <aside class="demo__live" aria-label="What the system shows">
            @php($tone = $alert && $alert->alert_status !== 'Resolved' ? 'fire' : ($warning && $warning->alert_status !== 'Resolved' ? 'warning' : 'clear'))
            <section class="apple-data-card demo__room is-{{ $done ? $tone : 'idle' }}">
                <header><span><i data-lucide="{{ $tone === 'fire' ? 'flame' : ($tone === 'warning' ? 'activity' : 'shield-check') }}"></i>{{ $node?->area?->name ?? 'No room' }}</span><small>{{ $node?->node_code }}</small></header>
                <p class="demo__state">@if(! $done)Waiting to start @elseif($tone === 'fire')Fire @elseif($tone === 'warning')Early warning @else All clear @endif</p>
                <dl class="demo__readings">
                    <div><dt>Temperature</dt><dd>{{ $reading ? number_format((float) $reading->temperature, 1).' °C' : '--' }}</dd></div>
                    <div><dt>Smoke</dt><dd>{{ $reading?->smoke_level ?? '--' }}</dd></div>
                    <div><dt>Flame</dt><dd>{{ $reading ? ($reading->flame_detected ? 'Yes' : 'No') : '--' }}</dd></div>
                </dl>
            </section>

            <section class="apple-data-card demo__panel">
                <h3>Alert</h3>
                @if($alert)
                    <p><b>{{ $alert->alert_type }}</b> <span class="apple-table-status {{ $alert->alert_status === 'Resolved' ? 'is-ok' : 'is-risk' }}">{{ $alert->alert_status === 'Resolved' ? 'Closed' : $alert->alert_status }}</span></p>
                    <ul class="demo__facts">
                        @if($lead = $alert->threshold_snapshot['pre_alarm']['lead_seconds'] ?? null)<li>The early warning came {{ $lead }} s before the flame.</li>@endif
                        @if($answer)<li>{{ $answer->user?->full_name ?? 'Someone' }} answered after {{ $Duration::duration($alert->triggered_at, $answer->acknowledged_at) }}.</li>@else<li>Nobody has answered yet.</li>@endif
                        @if($alert->resolved_at)<li>Closed after {{ $Duration::duration($alert->triggered_at, $alert->resolved_at) }}.</li>@endif
                    </ul>
                @elseif($warning)
                    <p><b>{{ $warning->alert_type }}</b> <span class="apple-table-status is-warn">Warning</span></p>
                    <ul class="demo__facts"><li>Climbing {{ $warning->threshold_snapshot['rate_of_rise']['temperature_rise_per_minute'] ?? '?' }} °C a minute. Now {{ rtrim(rtrim(number_format((float) $warning->triggerReading?->temperature, 1), '0'), '.') }} °C, still under this sensor's alarm level of {{ rtrim(rtrim(number_format((float) ($warning->threshold_snapshot['temperature_threshold'] ?? 0), 1), '0'), '.') }} °C.</li></ul>
                @else
                    <p class="demo__muted">No alert yet.</p>
                @endif
            </section>

            <section class="apple-data-card demo__panel">
                <h3>Roll call</h3>
                @if($board)
                    <dl class="demo__counts">
                        <div class="is-ok"><dt>Safe</dt><dd>{{ $board['safe']->count() }}</dd></div>
                        <div class="is-help"><dt>Need help</dt><dd>{{ $board['help']->count() }}</dd></div>
                        <div><dt>On duty, not answered</dt><dd>{{ $board['missing']->count() }}</dd></div>
                    </dl>
                @else
                    <p class="demo__muted">{{ $done >= 3 ? ($notes['gather'] ?? 'No roll call.') : 'Starts by itself when the fire is detected.' }}</p>
                @endif
            </section>

            <nav class="demo__links" aria-label="Open in the system">
                @if($alert ?? $warning)<a wire:navigate class="apple-filter-button" href="{{ route('admin.alerts', ['alert' => ($alert ?? $warning)->id]) }}"><i data-lucide="bell-ring"></i>Open the alert</a>@endif
                @if($board)<a wire:navigate class="apple-filter-button" href="{{ route('admin.roll-call') }}"><i data-lucide="user-round-check"></i>Roll call board</a>@endif
                @if($lobbyUrl)<a class="apple-filter-button" href="{{ $lobbyUrl }}" target="_blank" rel="noopener"><i data-lucide="monitor"></i>Lobby screen</a>@endif
                @if($alert)<a class="apple-filter-button" href="{{ route('admin.alerts.incident-report', $alert) }}" target="_blank" rel="noopener"><i data-lucide="file-text"></i>Alert report</a>@endif
            </nav>
        </aside>
    </div>

    @if($finished)
        <section class="apple-data-card demo__again">
            <p>Run it again from the start. You can keep this run on the Alerts page as a practice record, or remove it.</p>
            <div>
                <button type="button" class="apple-filter-button" wire:click="removeAndRestart" wire:confirm="Remove the practice alerts, readings and roll call from this run?"><i data-lucide="trash-2"></i>Remove this run and start over</button>
                <button type="button" class="apple-primary-button" wire:click="restart"><i data-lucide="rotate-ccw"></i>Run again</button>
            </div>
        </section>
    @endif
</div>
