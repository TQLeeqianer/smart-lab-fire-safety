<div class="apple-alert-workspace">
    <header class="apple-page-header"><div><h1>Alerts</h1><p>Live alerts and response.</p></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    <div class="apple-alert-filters admin-toolbar"><label>Status<select wire:model.live="status"><option value="Open">Open</option><option>New</option><option>Acknowledged</option><option>Resolved</option><option>All</option></select></label><label>Severity<select wire:model.live="severity"><option>All</option><option>Critical</option><option>High</option><option>Warning</option><option>Low</option></select></label><label>Sensor<select wire:model.live="nodeId"><option value="">All sensors</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }}</option>@endforeach</select></label></div>
    <div class="apple-alert-layout">
        <section class="apple-alert-cards" data-help="alert-list">
            @forelse($alerts as $alert)
                @php($severity = strtolower($alert->severity_level))
                <button wire:key="alert-{{ $alert->id }}" wire:click="selectAlert({{ $alert->id }})" class="apple-alert-card apple-alert-card--compact {{ $selectedAlert?->id === $alert->id ? 'is-selected' : '' }} {{ in_array($severity, ['critical', 'high']) ? 'is-critical' : 'is-medium' }}">
                    <span class="apple-alert-card-icon"><i data-lucide="{{ in_array($severity, ['critical', 'high']) ? 'triangle-alert' : 'activity' }}"></i></span><span class="apple-alert-card-content"><span><strong>{{ $alert->alert_type }}</strong><b>{{ ucfirst($alert->severity_level) }}</b><small>{{ $alert->triggered_at->isFuture() ? $alert->triggered_at->local()->format('d M, H:i') : $alert->triggered_at->diffForHumans() }}</small></span>@if(in_array($alert->alert_type, \App\Services\HazardEvaluationService::PRE_ALARM_TYPES, true))<p class="apple-alert-card-note">Readings in {{ $alert->sensorNode?->location ?? 'this room' }} are climbing fast, still below the alarm level.</p>@else<p>{{ $alert->sensorNode?->location ?? 'Unknown location' }} safety threshold has been exceeded.</p>@endif@if($badges[$alert->id] ?? null)<span class="alert-confidence-badge is-{{ $badges[$alert->id]['level'] }}">{{ $badges[$alert->id]['label'] }}</span>@endif<em><i data-lucide="radio-tower"></i>{{ $alert->sensorNode?->node_code ?? '--' }} <i data-lucide="map-pin"></i>{{ $alert->sensorNode?->location ?? '--' }}</em></span><i class="apple-alert-chevron" data-lucide="chevron-right"></i>
                </button>
            @empty <p class="apple-empty-state">{{ $status === 'Open' ? 'No open alerts. Everything is clear.' : 'No alerts match the selected filter.' }}</p>@endforelse
        </section>
        <aside class="apple-alert-detail" data-help="alert-detail" wire:key="alert-detail-{{ $selectedAlert?->id ?? 'none' }}" tabindex="0" aria-label="Alert details">
            @if($selectedAlert)
                @php($selectedSeverity = strtolower($selectedAlert->severity_level))
                <header><span class="apple-severity {{ in_array($selectedSeverity, ['critical', 'high']) ? 'is-critical' : '' }}">{{ ucfirst($selectedAlert->severity_level) }}</span><span>ID: AL-{{ str_pad((string) $selectedAlert->id, 4, '0', STR_PAD_LEFT) }}</span><span class="alert-brief__status is-{{ strtolower(str_replace(' ', '-', $selectedAlert->alert_status)) }}">{{ $selectedAlert->alert_status }}</span></header>
                <h2>{{ $selectedAlert->alert_type }}</h2>
                <p class="alert-brief__where">
                    @if($briefing['room']){{ $briefing['room']->name }}@if($briefing['building']) &middot; {{ $briefing['building']->name }}@endif &middot; @endif Sensor {{ $selectedAlert->sensorNode?->node_code ?? '--' }}
                    @if($briefing['roomUrl'])<a wire:navigate class="apple-primary-button alert-open-3d" href="{{ $briefing['roomUrl'] }}" data-alert-open-3d><i data-lucide="box"></i>Open room in 3D</a>@endif
                </p>
                @php($hotWork = app(\App\Services\HotWorkService::class)->forAlert($selectedAlert))
                @if($hotWork)
                    <p class="alert-hot-work" role="note"><i data-lucide="flame" aria-hidden="true"></i><span><b>Hot work {{ $selectedAlert->triggered_at->lt($hotWork->ends_at) ? 'was going on' : 'had just finished' }} in this room</b>{{ $hotWork->work }} by {{ $hotWork->done_by }}, {{ $hotWork->starts_at->local()->format('H:i') }} to {{ $hotWork->ends_at->local()->format('H:i') }} (permit issued by {{ $hotWork->issuer?->full_name ?? 'someone' }}). It may explain the heat or smoke, but check the room before closing this as a false alarm.</span></p>
                @endif

                @if($settledSince)
                    <p class="alert-settled" role="status" data-alert-settled><i data-lucide="circle-check" aria-hidden="true"></i><span><b>Readings back to normal since {{ $settledSince->copy()->timezone(config('app.operational_timezone'))->format('H:i') }}</b>Every reading has been below its alarm level for {{ $settledSince->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE) }}. Check the room, then close this alert as Resolved or False Alarm. It stays open until someone does.</span></p>
                @endif

                @if($confidence)
                    <section class="alert-confidence is-{{ $confidence['level'] }}" data-help="alert-confidence">
                        <h3><i data-lucide="gauge" aria-hidden="true"></i>How sure is this alert?<span class="alert-confidence-badge is-{{ $confidence['level'] }}">{{ $confidence['label'] }}</span></h3>
                        <ul>
                            @foreach($confidence['for'] as $reason)<li class="is-for"><i data-lucide="circle-check" aria-hidden="true"></i><span>{{ $reason }}</span></li>@endforeach
                            @foreach($confidence['against'] as $reason)<li class="is-against"><i data-lucide="circle-alert" aria-hidden="true"></i><span>{{ $reason }}</span></li>@endforeach
                            @if($confidence['for'] === [] && $confidence['against'] === [])<li class="is-against"><i data-lucide="circle-alert" aria-hidden="true"></i><span>Nothing else backs this alert up or explains it yet.</span></li>@endif
                        </ul>
                        <p>This only helps decide what to check first. Treat every alert as real until someone has looked at the room.</p>
                    </section>
                @endif

                <ol class="alert-steps" aria-label="Response progress" data-help="alert-steps">
                    {{-- The main line, timed: each step shows its clock time and how long after detection it came. --}}
                    @php($alertOpen = in_array($selectedAlert->alert_status, ['New', 'Acknowledged'], true))
                    @php($nextStep = collect($briefing['steps'])->search(fn (array $step) => ! $step['done']))
                    @foreach($briefing['steps'] as $step)
                        <li class="{{ $step['done'] ? 'is-done' : ($alertOpen && $loop->index === $nextStep ? 'is-current' : '') }}"><b>@if($step['done'])<i data-lucide="check" aria-hidden="true"></i>@else{{ $loop->iteration }}@endif</b><span>{{ $step['label'] }}</span><small>@if($step['at']){{ $step['at']->local()->format('H:i:s') }}@unless($loop->first)<em>+{{ \App\Services\IncidentReport::duration($selectedAlert->triggered_at, $step['at']) }}</em>@endunless @else{{ $step['done'] || ! $alertOpen ? '--' : 'Waiting' }}@endif</small></li>
                    @endforeach
                </ol>

                @php($escalation = $briefing['escalation'])
                @if($escalation['state'] === 'waiting')
                    <p class="alert-escalation is-warning"><i data-lucide="hourglass" aria-hidden="true"></i><span>Nobody has responded yet. If nobody responds, the team is alerted again at <strong>{{ $escalation['at']->local()->format('H:i') }}</strong> ({{ $escalation['minutes'] }} minutes after the alert).</span></p>
                @elseif($escalation['state'] === 'escalated')
                    <p class="alert-escalation is-danger"><i data-lucide="siren" aria-hidden="true"></i><span>Escalated at <strong>{{ $escalation['at']->local()->format('H:i') }}</strong> because nobody responded within {{ $escalation['minutes'] }} minutes.</span></p>
                @elseif($escalation['state'] === 'off')
                    <p class="alert-escalation"><i data-lucide="hourglass" aria-hidden="true"></i><span>Demo alerts and switched-off sensors are not escalated.</span></p>
                @endif

                @if(in_array($selectedAlert->alert_status, ['New', 'Acknowledged'], true) && $selectedAlert->alert_type !== 'Sensor Offline')
                    <x-admin.fire-advice :advice="$briefing['advice']" :add-url="auth()->user()?->hasPermission('asset.manage') ? route('admin.assets') : null" data-help="fire-advice" />
                @endif

                @if($alertOpen && $selectedAlert->alert_type !== 'Sensor Offline')
                    <section class="alert-call" data-help="alert-call" aria-label="AI call">
                        <div class="alert-call__text">
                            <h3><i data-lucide="phone-call" aria-hidden="true"></i>AI call</h3>
                            <p>Ask SafeLab AI about this alert by voice, or have it call the fire brigade and report where the fire is, who may be inside and what is in the room.</p>
                            @if($brigadeCalledAt)<p class="alert-call__done"><i data-lucide="phone-outgoing" aria-hidden="true"></i>Fire brigade called at {{ $brigadeCalledAt->local()->format('H:i') }}.</p>@endif
                        </div>
                        <div class="alert-call__actions">
                            <a class="apple-secondary-link" href="{{ $staffCallUrl }}" target="_blank" rel="noopener"><i data-lucide="phone"></i>Talk to SafeLab AI</a>
                            @if(auth()->user()?->hasPermission('alert.acknowledge'))
                                <button class="alert-call__brigade" type="button" wire:click="callBrigade({{ $selectedAlert->id }})" wire:loading.attr="disabled" wire:target="callBrigade"
                                    @if($brigadeContact) wire:confirm="Call {{ $brigadeContact }}? SafeLab AI will report this fire to them." @endif>
                                    <i data-lucide="siren"></i><span wire:loading.remove wire:target="callBrigade">Call Bomba (AI)</span><span wire:loading wire:target="callBrigade">Calling...</span>
                                </button>
                                {{-- The real emergency line. The phone's dialler opens; nothing is called until the person presses call. --}}
                                <a class="alert-call__999" href="tel:999"><i data-lucide="phone-call"></i>Call 999</a>
                            @endif
                        </div>
                        @if($brigadeCall)
                            <div class="alert-call__result {{ $brigadeCall['ok'] ? 'is-ok' : 'is-warning' }}" role="status">
                                <p>{{ $brigadeCall['message'] }}</p>
                                <div class="alert-call__qr">{!! \App\Support\QrCode::svg($brigadeCall['url']) !!}<span>Or scan to answer the fire brigade call on another phone. <a href="{{ $brigadeCall['url'] }}" target="_blank" rel="noopener">Open it here</a>.</span></div>
                            </div>
                        @endif
                    </section>
                @endif

                <div class="apple-alert-actions alert-respond" data-help="alert-respond">
                    @if($actionError)<p class="alert-respond__error" role="alert"><i data-lucide="circle-alert"></i><span>{{ $actionError }}</span></p>@endif
                    @if($successMessage)<p class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</p>@endif
                    @php($canAcknowledgeAlert = auth()->user()?->hasPermission('alert.acknowledge'))
                    @php($canResolveAlert = auth()->user()?->hasPermission('alert.resolve'))
                    @if($selectedAlert->alert_status === 'New' && $canAcknowledgeAlert)
                        <label><span>Notes</span><textarea wire:model="incidentRemarks" rows="3" placeholder="What did you see? (optional)"></textarea>@error('incidentRemarks')<small>{{ $message }}</small>@enderror</label>
                        <button class="apple-primary-button" type="button" wire:click="acknowledge({{ $selectedAlert->id }})" wire:loading.attr="disabled" wire:target="acknowledge"><i data-lucide="badge-check"></i><span wire:loading.remove wire:target="acknowledge">I'm responding</span><span wire:loading wire:target="acknowledge">Saving...</span></button>
                    @elseif($selectedAlert->alert_status === 'Acknowledged' && ($canAcknowledgeAlert || $canResolveAlert))
                        @if($canAcknowledgeAlert)
                            <label><span>Notes</span><textarea wire:model="incidentRemarks" rows="3" placeholder="Add to what you saw or did"></textarea>@error('incidentRemarks')<small>{{ $message }}</small>@enderror</label>
                        @endif
                        @if($canResolveAlert)
                            <label><span>Resolution remarks <em class="ml-required">Required</em></span><textarea wire:model="resolutionRemarks" rows="2" placeholder="Required: what you found and how it was closed" aria-required="true" maxlength="2000"></textarea>@error('resolutionRemarks')<small>{{ $message }}</small>@enderror</label>
                        @endif
                        <div class="apple-alert-action-row">@if($canAcknowledgeAlert)<button class="apple-filter-button" type="button" wire:click="updateRemarks({{ $selectedAlert->id }})" wire:loading.attr="disabled" wire:target="updateRemarks"><i data-lucide="save"></i>Save Remarks</button>@endif @if($canResolveAlert)<button class="apple-filter-button" type="button" wire:click="resolve({{ $selectedAlert->id }}, 'False Alarm')" wire:confirm="Mark this alert as a false alarm?">False Alarm</button><button class="apple-primary-button" type="button" wire:click="resolve({{ $selectedAlert->id }}, 'Resolved')" wire:confirm="Confirm this incident is resolved?"><i data-lucide="circle-check-big"></i>Resolve</button>@endif</div>
                    @elseif(in_array($selectedAlert->alert_status, ['New', 'Acknowledged'], true))
                        <span class="apple-table-status">{{ $selectedAlert->alert_status }}</span>
                    @else
                        <span class="apple-table-status is-ok">{{ $selectedAlert->resolution_type ?? $selectedAlert->alert_status }}{{ $selectedAlert->resolver ? ' by '.$selectedAlert->resolver->full_name : '' }}</span>
                        @if($selectedAlert->resolution_remarks)<p>{{ $selectedAlert->resolution_remarks }}</p>@endif
                    @endif
                </div>

                @if($selectedAlert->alert_type !== 'Sensor Offline')
                    @php($signedIn = app(\App\Services\RoomSignInService::class)->atAlert($selectedAlert))
                    @php($open = in_array($selectedAlert->alert_status, ['New', 'Acknowledged'], true))
                    @php($stillIn = $signedIn->whereNull('left')->count())
                    <section class="alert-brief__people alert-inside {{ $open && $stillIn ? 'is-danger' : '' }}" data-help="alert-inside">
                        <h3><i data-lucide="door-open"></i>{{ $open ? 'Who is in the room' : 'Who was in the room' }}@if($signedIn->isNotEmpty())<span class="alert-inside__count">{{ $stillIn ? $stillIn.' still signed in' : 'all left' }}</span>@endif</h3>
                        @forelse($signedIn as $person)
                            <p class="alert-brief__person"><strong>{{ $person['name'] }}</strong><small>{{ $person['cameLater'] ? 'Came in at' : 'In since' }} {{ $person['since']->local()->format('H:i') }}</small><span class="alert-inside__state {{ $person['left'] ? 'is-out' : 'is-in' }}">{{ $person['left'] ? 'Left at '.$person['left']->local()->format('H:i') : ($open ? 'Still signed in' : 'Did not sign out') }}</span></p>
                        @empty
                            <p class="apple-empty-state">Nobody had signed in at the lab door when this alert went off.</p>
                        @endforelse
                        <p class="alert-brief__note">From the lab door sign-in. Not everyone signs in, so check the room anyway.</p>
                    </section>
                @endif

                <section class="alert-brief__people">
                    <h3><i data-lucide="users-round"></i>Who is responding</h3>
                    @forelse($briefing['responders'] as $responder)
                        <p class="alert-brief__person"><strong>{{ $responder->user?->full_name ?? 'Unknown user' }}</strong><small>Since {{ $responder->acknowledged_at?->local()->format('H:i') }}</small>@if($responder->remarks)<span>{{ $responder->remarks }}</span>@endif</p>
                    @empty
                        <p class="apple-empty-state">Nobody has responded yet.</p>
                    @endforelse
                    @if($briefing['notified']->isNotEmpty())<p class="alert-brief__note">Alert sent to {{ $briefing['notified']->join(', ', ' and ') }}.@if($briefing['opened']->isNotEmpty()) Opened by {{ $briefing['opened']->join(', ', ' and ') }}.@endif</p>@endif
                </section>

                <section>
                    <h3><i data-lucide="activity"></i>Trigger Reading</h3>
                    @if($briefing['readings'])
                        <table class="alert-readings">
                            <thead><tr><th scope="col">Reading</th><th scope="col">At the alert</th><th scope="col">Alarm level</th></tr></thead>
                            <tbody>
                                @foreach($briefing['readings'] as $reading)
                                    <tr class="{{ $reading['over'] ? 'is-over' : '' }}"><th scope="row">{{ $reading['label'] }}</th><td>{{ $reading['value'] }}@if($reading['over']) <b>Over</b>@endif</td><td>{{ $reading['limit'] ?? '--' }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                        <p class="alert-brief__note">Recorded {{ $selectedAlert->triggerReading->recorded_at?->local()->format('d M, H:i') }} by {{ $selectedAlert->sensorNode?->node_code ?? '--' }}.</p>
                        @if($briefing['trend'])<p class="alert-brief__note alert-brief__trend">{{ $briefing['trend'] }}</p>@endif
                        @if($selectedAlert->sensorNode)<p class="alert-brief__note"><a wire:navigate class="apple-room-link" href="{{ route('admin.sensor-nodes.history', $selectedAlert->sensorNode) }}">See this sensor's readings over time</a></p>@endif
                    @else
                        <p class="apple-empty-state">No reading available.</p>
                    @endif
                </section>

                <section>
                    @php($atRisk = $briefing['atRisk'])
                    <h3><i data-lucide="package"></i>Equipment at risk @if($atRisk['items'])<span class="alert-brief__total">RM {{ number_format($atRisk['total'], 2) }}</span>@endif</h3>
                    @if($briefing['map'] && $briefing['map']['source'])
                        <svg class="alert-map" viewBox="-4 -4 108 108" role="img" aria-label="Room plan with the alerting sensor and nearby equipment">
                            <polygon class="alert-map__room" points="{{ collect($briefing['map']['outline'])->map(fn ($point) => ($point[0] * 100).','.($point[1] * 100))->join(' ') }}" />
                            @php([$sx, $sy] = [$briefing['map']['source'][0] * 100, $briefing['map']['source'][1] * 100])
                            <circle class="alert-map__ring" cx="{{ $sx }}" cy="{{ $sy }}" r="{{ 2 * 100 / \App\Services\AlertBriefing::ROOM_MODEL_METRES }}" />
                            <circle class="alert-map__ring" cx="{{ $sx }}" cy="{{ $sy }}" r="{{ 4 * 100 / \App\Services\AlertBriefing::ROOM_MODEL_METRES }}" />
                            @foreach($atRisk['items'] as $item)
                                @if($item['position'])<g class="alert-map__item"><circle cx="{{ $item['position'][0] * 100 }}" cy="{{ $item['position'][1] * 100 }}" r="3.4" /><text x="{{ $item['position'][0] * 100 }}" y="{{ $item['position'][1] * 100 }}">{{ $loop->iteration }}</text><title>{{ $item['name'] }}</title></g>@endif
                            @endforeach
                            <circle class="alert-map__source" cx="{{ $sx }}" cy="{{ $sy }}" r="3" />
                        </svg>
                    @endif
                    @forelse($atRisk['items'] as $item)
                        <p class="alert-risk-item"><b>{{ $loop->iteration }}</b><span><strong>{{ $item['name'] }}</strong><small>{{ $item['type'] ?? 'Equipment' }}</small></span><span class="alert-risk-item__distance">{{ $item['metres'] === null ? 'Not placed' : 'about '.number_format($item['metres'], 1).' m' }}</span><span>{{ $item['value'] === null ? '--' : 'RM '.number_format($item['value'], 2) }}</span></p>
                    @empty
                        <p class="apple-empty-state">No equipment is recorded in this room.</p>
                    @endforelse
                    @if($atRisk['items'])
                        <p class="alert-brief__note">{{ $atRisk['recorded'] ? 'Recorded when the alert started.' : 'Nothing was recorded when the alert started, so this is what is in the room now.' }} Distance is measured from the sensor on the room plan, which the 3D room draws {{ \App\Services\AlertBriefing::ROOM_MODEL_METRES }} m across, so treat it as a guide.</p>
                    @endif
                </section>

                <section>
                    <h3><i data-lucide="history"></i>Timeline</h3>
                    <ol class="alert-timeline">
                        @foreach($briefing['timeline'] as $event)
                            <li class="is-{{ $event['tone'] }}"><time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->local()->format('H:i:s') }}</time><span>{{ $event['text'] }}</span></li>
                        @endforeach
                    </ol>
                </section>
                <footer class="apple-alert-actions">
                    <a class="apple-secondary-link" href="{{ route('admin.alerts.incident-report', $selectedAlert) }}" target="_blank" rel="noopener" data-help="incident-report"><i data-lucide="file-text"></i>Alert report (PDF)</a>
                    @if($selectedAlert->rollCall)<a wire:navigate class="apple-secondary-link" href="{{ route('admin.roll-call') }}"><i data-lucide="user-round-check"></i>Roll call: {{ $selectedAlert->rollCall->checkIns()->where('needs_help', false)->count() }} safe, {{ $selectedAlert->rollCall->checkIns()->where('needs_help', true)->count() }} need help</a>@endif
                    @php($replayArea = $selectedAlert->sensorNode?->area)
                    @if($replayArea && (auth()->user()?->hasPermission('settings.manage') || $replayArea->floorPlans->contains('status', 'Published')))
                        @if(in_array($selectedAlert->alert_status, ['New', 'Acknowledged'], true))<a class="apple-secondary-link" href="{{ route('admin.areas.twin', $replayArea).'?presentation=1' }}"><i data-lucide="monitor"></i>Live room map</a>@endif
                        @if(config('app.show_replay_links'))<a class="apple-secondary-link" href="{{ route('admin.areas.twin', $replayArea).'?presentation=1&replay='.$selectedAlert->id }}"><i data-lucide="history"></i>Replay alert</a>@endif
                    @endif
                    @if($selectedAlert->sensorNode?->area_id && in_array($selectedAlert->alert_type, \App\Services\RollCallService::EVACUATION_TYPES, true) && auth()->user()?->hasPermission('claim.manage'))<a wire:navigate class="apple-secondary-link" href="{{ route('admin.claims', ['alert' => $selectedAlert->id]) }}"><i data-lucide="receipt"></i>Loss &amp; claim</a>@endif
                    @if(auth()->user()?->hasPermission('asset.manage'))<a wire:navigate class="apple-secondary-link" href="{{ route('admin.assets') }}"><i data-lucide="package-search"></i>All equipment</a>@endif
                </footer>
            @else <p class="apple-empty-state">Select an alert to inspect its details.</p>@endif
        </aside>
    </div>
</div>
