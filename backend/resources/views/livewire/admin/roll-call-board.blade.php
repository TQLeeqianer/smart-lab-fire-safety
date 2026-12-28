<div class="apple-collection-page roll-call-page" @if($running) wire:poll.4s @endif>
    <header class="apple-page-header"><div><h1>Roll call</h1><p>Who is safe at the assembly point. A fire alert starts it.</p></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @php($canRun = auth()->user()->hasPermission('alert.acknowledge'))
    @php($canSetUp = auth()->user()->hasPermission('settings.manage'))

    @forelse($buildings as $building)
        @php($point = $building->musterPoint)
        @php($call = $point?->activeRollCall)
        <section class="apple-data-card roll-call {{ $call ? 'is-running' : '' }}" wire:key="building-{{ $building->id }}" @if($loop->first) data-help="roll-call-building" @endif>
            <header class="apple-inventory-heading roll-call__head">
                <div><h2>{{ $building->name }}</h2><p>@if($point)@if($call?->movedToBackup())Assembly point: <s>{{ $point->name }}</s> <b>{{ $point->backup_name }}</b> (backup)@else Assembly point: <b>{{ $point->name }}</b>@if($point->hasBackup()) &middot; backup: {{ $point->backup_name }}@endif @endif @else No assembly point yet @endif</p></div>
                <div class="roll-call__actions">
                    <a class="apple-filter-button" href="{{ \App\Http\Controllers\Web\LobbyController::link($building) }}" target="_blank" rel="noopener" @if($loop->first) data-help="lobby-screen" @endif><i data-lucide="monitor"></i>Lobby screen</a>
                    <a class="apple-filter-button" href="{{ route('admin.fire-brigade.poster', $building) }}" target="_blank" rel="noopener" @if($loop->first) data-help="fire-brigade" @endif><i data-lucide="siren"></i>Fire brigade info</a>
                    <a class="apple-filter-button" href="{{ route('admin.roll-call.safety-signs', $building) }}" target="_blank" rel="noopener" @if($loop->first) data-help="safety-signs" @endif><i data-lucide="printer"></i>Door safety signs</a>
                @if($point)
                        <a class="apple-filter-button" href="{{ route('admin.roll-call.poster', $point) }}" target="_blank" rel="noopener" @if($loop->first) data-help="roll-call-poster" @endif><i data-lucide="qr-code"></i>QR poster</a>
                        <a class="apple-filter-button" href="{{ route('admin.roll-call.door-codes', $building) }}" target="_blank" rel="noopener" @if($loop->first) data-help="door-codes" @endif><i data-lucide="door-open"></i>Door QR codes</a>
                        @if($canRun)
                            @if($call)<button type="button" class="apple-filter-button" wire:click="end({{ $call->id }})" wire:confirm="End this roll call?">End roll call</button>
                            @else<button type="button" class="apple-primary-button" wire:click="start({{ $point->id }})" @if($loop->first) data-help="roll-call-start" @endif><i data-lucide="user-round-check"></i>Start roll call</button>@endif
                        @endif
                @endif
                </div>
            </header>

            @if(! $point)
                @if($canSetUp)
                    <form class="roll-call__setup" wire:submit="savePoint({{ $building->id }})">
                        <label class="apple-operations-field"><span>Where do people gather after leaving {{ $building->name }}?</span><input wire:model="pointNames.{{ $building->id }}" placeholder="Car park A, next to the guardhouse" aria-invalid="{{ $errors->has('pointNames.'.$building->id) ? 'true' : 'false' }}">@error('pointNames.'.$building->id)<small>{{ $message }}</small>@enderror</label>
                        <button class="apple-primary-button" type="submit"><i data-lucide="save"></i>Save assembly point</button>
                    </form>
                @else
                    <p class="apple-empty-state">Ask an administrator to set this building's assembly point.</p>
                @endif
            @elseif($call)
                @php($board = $boards[$call->id])
                <div class="roll-call__live">
                    <p class="roll-call__since"><span class="roll-call__pulse" aria-hidden="true"></span>Running since {{ $call->started_at->local()->format('H:i') }}
                        @if($call->alert) &middot; started by the {{ $call->alert->alert_type }} alert @elseif($call->starter) &middot; started by {{ $call->starter->full_name }} @endif
                        @if($call->practice) &middot; <b>practice</b> @endif
                    </p>
                    @if($point->hasBackup() && $canRun)
                        @if($call->movedToBackup())
                            <div class="roll-call__moved" role="status" data-help="roll-call-backup"><i data-lucide="signpost"></i><div><b>Everyone was sent to {{ $point->backup_name }}.</b><span>Phones, the lobby screen and the QR page now say {{ $point->name }} cannot be used.</span></div>
                                <button type="button" class="apple-filter-button" wire:click="moveToBackup({{ $call->id }}, true)" wire:confirm="Send everyone back to {{ $point->name }}?">Use {{ $point->name }} again</button></div>
                        @else
                            <div class="roll-call__backup" data-help="roll-call-backup"><span>{{ $point->name }} blocked or unsafe?</span>
                                <button type="button" class="apple-primary-button" wire:click="moveToBackup({{ $call->id }})" wire:confirm="Send everyone to {{ $point->backup_name }} instead of {{ $point->name }}? Every phone is told at once."><i data-lucide="signpost"></i>Send everyone to {{ $point->backup_name }}</button></div>
                        @endif
                    @endif
                    <div class="roll-call__counts">
                        <article data-help="roll-call-at-start"><strong>{{ $board['atStartOut']->count() }}/{{ $board['atStart']->count() }}</strong><span>Scanned in when the alarm went off, now out</span></article>
                        <article class="is-ok"><strong>{{ $board['safe']->count() }}</strong><span>Safe</span></article>
                        <article class="is-risk"><strong>{{ $board['help']->count() }}</strong><span>Need help</span></article>
                        <article class="is-risk"><strong>{{ $board['inside']->count() }}</strong><span>Signed in to a lab, not out yet</span></article>
                        <article class="is-warn"><strong>{{ $board['missing']->count() }}</strong><span>On duty or in class, no answer</span></article>
                    </div>
                    @php($canTick = auth()->user()->hasPermission('alert.acknowledge'))
                    @php($stateLabels = ['confirmed' => 'Seen', 'said_safe' => 'Says safe, not confirmed', 'phone_out' => 'Out, phone agrees', 'mismatch' => 'Still near the lab?', 'maybe_here' => 'Phone is here', 'help' => 'Needs help', 'inside' => 'Signed in to lab', 'no_answer' => 'No answer'])
                    @if($board['mismatch']->isNotEmpty())
                        <p class="roll-call__mismatch" role="alert"><i data-lucide="triangle-alert"></i>Said safe, but the phone still hears a lab: {{ $board['mismatch']->map(fn ($c) => $c->name)->join(', ') }}. Check them by eye.</p>
                    @endif
                    @foreach($board['classes'] as $class)
                        @php($c = $class['class'])
                        <section class="roll-call__class" wire:key="class-{{ $call->id }}-{{ $c->id }}">
                            <header><div><h3>{{ $c->name }}</h3><small>{{ $c->room?->name }} &middot; @if($c->today?->status === 'covered'){{ $c->teacher?->full_name }}, covering for {{ $c->lecturer?->full_name }}@elseif($c->today?->status === 'leave'){{ $c->lecturer?->full_name }} is on leave, no cover: the lab manager ticks this list @else{{ $c->lecturer?->full_name ?? 'No lecturer' }}@endif &middot; {{ $class['students']->where('state', 'confirmed')->count() }}/{{ $class['students']->count() }} seen &middot; {{ $class['attended'] }} scanned in today{{ $class['lecturerIn'] ? ' (lecturer in)' : '' }}</small></div>
                                @if($canTick)<button type="button" class="apple-primary-button" wire:click="tickClass({{ $call->id }}, {{ $c->id }})"><i data-lucide="check-check"></i>Whole class here</button>@endif</header>
                            <ul>@foreach($class['students'] as $student)
                                <li class="is-{{ $student['state'] }}" wire:key="st-{{ $call->id }}-{{ $student['user']->id }}">
                                    @if($canTick)<button type="button" wire:click="tick({{ $call->id }}, {{ $student['user']->id }})" aria-pressed="{{ $student['state'] === 'confirmed' ? 'true' : 'false' }}" aria-label="{{ $student['state'] === 'confirmed' ? 'Untick' : 'Tick' }} {{ $student['user']->full_name }}"><i data-lucide="{{ $student['state'] === 'confirmed' ? 'check' : 'circle' }}"></i></button>@endif
                                    <b>{{ $student['user']->full_name }}</b><span>{{ $stateLabels[$student['state']] ?? $student['state'] }}@unless($student['scannedIn']) &middot; did not scan in today @endunless</span>
                                </li>
                            @endforeach</ul>
                        </section>
                    @endforeach
                    <div class="roll-call__lists">
                        @if($board['inside']->isNotEmpty())
                            <div class="roll-call__list is-risk" data-help="roll-call-inside"><h3>Signed in to a lab, not out yet</h3><ul>@foreach($board['inside'] as $presence)<li wire:key="inside-{{ $presence->id }}"><b>{{ $presence->name }}</b><span>In {{ $presence->room?->name }} since {{ $presence->signed_in_at->local()->format('H:i') }}</span></li>@endforeach</ul></div>
                        @endif
                        @if($board['help']->isNotEmpty())
                            <div class="roll-call__list is-risk"><h3>Need help</h3><ul>@foreach($board['help'] as $person)<li wire:key="help-{{ $person->id }}"><b>{{ $person->name }}</b><span>{{ ($person->area?->name ?? $person->room) ? 'In '.($person->area?->name ?? $person->room).($person->area?->floor ? ', floor '.$person->area->floor : '').' · ' : '' }}@if($person->answers['trapped'] ?? false)<b class="roll-call__flag">TRAPPED</b> @endif @if($person->answers['injured'] ?? false)<b class="roll-call__flag">HURT</b> @endif @if($person->answers['breathing'] ?? false)<b class="roll-call__flag">HARD TO BREATHE</b> @endif{{ $person->checked_in_at->local()->format('H:i:s') }}@if($person->latitude !== null) · <a href="https://maps.google.com/?q={{ $person->latitude }},{{ $person->longitude }}" target="_blank" rel="noopener">map</a>@endif</span></li>@endforeach</ul></div>
                        @endif
                        <div class="roll-call__list"><h3>Safe</h3>@if($board['safe']->isEmpty())<p>Nobody has checked in yet.</p>@else<ul>@foreach($board['safe'] as $person)<li wire:key="safe-{{ $person->id }}"><b>{{ $person->name }}</b><span>{{ $person->room ? 'Was in '.$person->room.' · ' : '' }}{{ $person->checked_in_at->local()->format('H:i:s') }}</span></li>@endforeach</ul>@endif</div>
                        <div class="roll-call__list is-warn"><h3>On duty or in class, no answer</h3>@if($board['missing']->isEmpty())<p>Everyone on duty or in class has answered.</p>@else<ul>@foreach($board['missing'] as $person)<li wire:key="missing-{{ $person->id }}"><b>{{ $person->full_name }}</b>@if($person->phone_number)<span>{{ $person->phone_number }}</span>@endif</li>@endforeach</ul>@endif</div>
                    </div>
                </div>
            @else
                <div class="roll-call__idle">
                    @php($insideNow = $inside[$building->id] ?? collect())
                    <h3>Signed in to a lab now: {{ $insideNow->count() }}</h3>
                    @if($insideNow->isNotEmpty())<ul class="roll-call__inside">@foreach($insideNow->groupBy(fn ($presence) => $presence->room?->name) as $roomName => $people)<li><span>{{ $roomName }}</span><b>{{ $people->pluck('name')->join(', ') }}</b></li>@endforeach</ul>@else<p class="roll-call__hint">Put the door QR codes up so people sign in when they go into a lab.</p>@endif
                    @if($point->rollCalls->isEmpty())
                        <p class="apple-empty-state">No roll calls yet. Print the QR poster and put it up at {{ $point->name }}.</p>
                    @else
                        <h3>Past roll calls</h3>
                        <ul>@foreach($point->rollCalls as $past)<li><span>{{ $past->started_at->local()->format('d M Y, H:i') }}{{ $past->practice ? ' (practice)' : '' }}</span><b>{{ $past->safe_count }} safe{{ $past->help_count ? ', '.$past->help_count.' needed help' : '' }}</b></li>@endforeach</ul>
                    @endif
                    @if($canSetUp)
                        <form class="roll-call__rename" wire:submit="savePoint({{ $building->id }})"><label class="apple-operations-field"><span>Assembly point</span><input wire:model="pointNames.{{ $building->id }}">@error('pointNames.'.$building->id)<small>{{ $message }}</small>@enderror</label><button class="apple-filter-button" type="submit">Rename</button></form>
                    @endif
                </div>
            @endif
        </section>
    @empty
        <p class="apple-empty-state">Add a building first in Buildings &amp; rooms.</p>
    @endforelse
</div>
