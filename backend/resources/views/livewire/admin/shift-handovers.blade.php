<div class="apple-collection-page handover-page">
    @php($canWrite = auth()->user()->hasPermission('alert.acknowledge'))
    <header class="apple-page-header">
        <div><h1>Shift handover</h1><p>When a rostered shift ends, a handover sheet is made for the next one: the alerts on the shift, what is still open, and the sensors and fire equipment that need a look.</p></div>
        <div class="apple-header-actions">
            @if($handover)<a class="apple-filter-button" href="{{ route('admin.shift-handovers.pdf', $handover) }}" target="_blank" rel="noopener"><i data-lucide="file-text"></i>PDF</a>@endif
            @if($canWrite)<button type="button" class="apple-primary-button" wire:click="makeNow" data-help="handover-make"><i data-lucide="clipboard-list"></i>Make handover now</button>@endif
        </div>
    </header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @error('makeNow')<p class="apple-form-error" role="alert">{{ $message }}</p>@enderror

    @if($handovers->isEmpty())
        <section class="apple-data-card"><p class="apple-empty-state">No handovers yet. One is made a few minutes after each shift in the Duty roster ends (background checks must be running: <code>php artisan schedule:work</code>). To try it now, click Make handover now while someone is on duty.</p></section>
    @else
        <div class="handover">
            <nav class="apple-data-card handover__list" aria-label="Handovers" data-help="handover-list">
                <h2>Recent shifts</h2>
                @foreach($handovers as $item)
                    @php($open = count($item->summary['open'] ?? []))
                    <button type="button" wire:click="select({{ $item->id }})" class="{{ $handover?->id === $item->id ? 'is-selected' : '' }}" aria-current="{{ $handover?->id === $item->id ? 'true' : 'false' }}">
                        <b>{{ $item->label() }}</b>
                        <small>{{ $item->summary['counts']['alerts'] ?? 0 }} {{ str('alert')->plural($item->summary['counts']['alerts'] ?? 0) }} &middot; {{ $open }} still open @if(! $item->complete)&middot; so far @endif @if($item->notes)&middot; notes @endif</small>
                    </button>
                @endforeach
            </nav>

            @if($handover)
                @php($s = $handover->summary)
                <article class="handover__sheet" wire:key="handover-{{ $handover->id }}">
                    <section class="apple-data-card handover__head">
                        <div>
                            <h2>{{ $handover->label() }}</h2>
                            <p>@if($handover->complete)Made when the shift ended.@else<span class="apple-table-status is-warn">Shift so far</span> Covers the shift up to {{ \Illuminate\Support\Carbon::parse($s['until'])->local()->format('H:i') }}; it is made again when the shift ends.@endif</p>
                            <p class="handover__staff"><b>On duty:</b> @forelse($s['staff'] as $person){{ $person['name'] }}@if($person['substitute']) (substitute)@endif <span class="handover__muted">({{ $person['attendance'] }})</span>@if(! $loop->last), @endif @empty Nobody was rostered. @endforelse</p>
                        </div>
                        <dl class="handover__stats">
                            <div><dt>Alerts on this shift</dt><dd>{{ $s['counts']['alerts'] }}</dd></div>
                            <div class="{{ count($s['open']) ? 'is-risk' : '' }}"><dt>Still open</dt><dd>{{ count($s['open']) }}</dd></div>
                            <div class="{{ count($s['sensors']) ? 'is-warn' : '' }}"><dt>Sensors to look at</dt><dd>{{ count($s['sensors']) }}</dd></div>
                            <div class="{{ count($s['equipment']) ? 'is-warn' : '' }}"><dt>Fire equipment due</dt><dd>{{ count($s['equipment']) }}</dd></div>
                        </dl>
                    </section>

                    <section class="apple-data-card handover__notes" data-help="handover-notes">
                        <h3>Notes for the next shift</h3>
                        @if($canWrite)
                            <form wire:submit="saveNotes">
                                <textarea wire:model="notes" rows="3" maxlength="2000" placeholder="Anything the next shift should know, for example: the fume hood in Chemistry Lab is being repaired, keep the door shut."></textarea>
                                @error('notes')<small class="apple-form-error">{{ $message }}</small>@enderror
                                <div class="handover__notes-foot"><span class="handover__muted">@if($handover->notes_at)Last saved by {{ $handover->notesAuthor?->full_name ?? 'someone' }}, {{ $handover->notes_at->local()->format('j M, H:i') }}@endif</span><button type="submit" class="apple-primary-button">Save notes</button></div>
                            </form>
                        @else
                            <p>{{ $handover->notes ?: 'No notes were left.' }}</p>
                        @endif
                    </section>

                    <section class="apple-data-card">
                        <h3>Still open</h3>
                        @forelse($s['open'] as $alert)
                            <a wire:navigate class="handover__row is-risk" href="{{ route('admin.alerts', ['alert' => $alert['id']]) }}"><span><b>{{ $alert['type'] }}</b> in {{ $alert['room'] }}@if($alert['practice']) <em class="handover__tag">Practice</em>@endif</span><small>{{ $alert['status'] }} &middot; since {{ \Illuminate\Support\Carbon::parse($alert['at'])->local()->format('j M, H:i') }}</small></a>
                        @empty
                            <p class="apple-empty-state">No open alerts. Nothing to pick up.</p>
                        @endforelse
                    </section>

                    <section class="apple-data-card">
                        <h3>Alerts on this shift</h3>
                        @forelse($s['alerts'] as $alert)
                            <div class="handover__row"><span><b>{{ \Illuminate\Support\Carbon::parse($alert['at'])->local()->format('H:i') }}</b> {{ $alert['type'] }} in {{ $alert['room'] }}@if($alert['practice']) <em class="handover__tag">Practice</em>@endif</span><small>@if($alert['acknowledgedBy'])Answered by {{ $alert['acknowledgedBy'] }} after {{ $alert['acknowledgedAfter'] }}. @endif @if($alert['resolvedBy'])Closed by {{ $alert['resolvedBy'] }}.@elseif(in_array($alert['status'], ['New', 'Acknowledged'], true))Still open.@else{{ $alert['status'] }}.@endif</small></div>
                        @empty
                            <p class="apple-empty-state">A quiet shift: no alerts.</p>
                        @endforelse
                        @foreach($s['rollCalls'] as $call)
                            <div class="handover__row"><span><b>{{ \Illuminate\Support\Carbon::parse($call['started'])->local()->format('H:i') }}</b> Roll call at {{ $call['point'] ?? 'the assembly point' }}@if($call['practice']) <em class="handover__tag">Practice</em>@endif</span><small>{{ $call['safe'] }} safe, {{ $call['help'] }} needed help{{ $call['ended'] ? '' : ', still running' }}</small></div>
                        @endforeach
                    </section>

                    <div class="handover__pair">
                        <section class="apple-data-card">
                            <h3>Sensors to look at</h3>
                            @forelse($s['sensors'] as $sensor)
                                <div class="handover__row {{ $sensor['risk'] === 'high' ? 'is-risk' : 'is-warn' }}"><span><b>{{ $sensor['code'] }}</b>@if($sensor['room']) &middot; {{ $sensor['room'] }}@endif</span><small>{{ $sensor['problem'] }}</small></div>
                            @empty
                                <p class="apple-empty-state">Every sensor is online and healthy.</p>
                            @endforelse
                        </section>
                        <section class="apple-data-card">
                            <h3>Fire equipment due</h3>
                            @forelse($s['equipment'] as $item)
                                <div class="handover__row is-warn"><span><b>{{ $item['name'] }}</b> &middot; {{ $item['room'] }}</span><small>{{ $item['problem'] }}</small></div>
                            @empty
                                <p class="apple-empty-state">All fire equipment is checked and in date.</p>
                            @endforelse
                        </section>
                    </div>

                    @if($s['repairs'])
                        <section class="apple-data-card">
                            <h3>Repairs still open</h3>
                            @foreach($s['repairs'] as $repair)
                                <div class="handover__row"><span><b>{{ $repair['title'] }}</b>@if($repair['room']) &middot; {{ $repair['room'] }}@endif</span><small>{{ $repair['status'] }}@if($repair['priority']) &middot; {{ $repair['priority'] }} priority @endif</small></div>
                            @endforeach
                        </section>
                    @endif

                    @if($s['next'])
                        <p class="handover__next"><i data-lucide="arrow-right"></i>Next shift: {{ \Illuminate\Support\Carbon::parse($s['next']['start'])->local()->format('D j M, H:i') }} to {{ \Illuminate\Support\Carbon::parse($s['next']['end'])->local()->format('H:i') }} &middot; {{ $s['next']['staff'] ? implode(', ', $s['next']['staff']) : 'nobody named' }}</p>
                    @endif
                </article>
            @endif
        </div>
    @endif
</div>
