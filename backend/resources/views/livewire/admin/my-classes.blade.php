<div class="apple-collection-page my-classes" @if($live) wire:poll.10s @endif>
    <header class="apple-page-header"><div><h1>My classes</h1><p>Your classes for the next two weeks. Away on a day? Say so here and pick who covers, so every class has someone holding its list in a fire. Moving one week's class to another day? Use Move to another day.</p></div></header>
    @if($successMessage)<div class="apple-action-success" role="status"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    <livewire:admin.door-check-in key="door-check-in" />

    <section class="apple-data-card">
        @if($dates->isEmpty())
            <p class="apple-empty-state">No classes in the next two weeks. Classes come from the timetable the lab manager uploads.</p>
        @else
            <ul class="my-classes__list">
                @foreach($dates as $row)
                    @php($c = $row['class'])
                    @php($key = $c->id.'-'.$row['date']->toDateString())
                    @php($moved = $row['day']?->session === 'moved')
                    @php($times = $row['session'] ?? ['starts_at' => (string) $c->starts_at, 'ends_at' => (string) $c->ends_at])
                    <li class="my-classes__item {{ $row['asked'] ? 'is-asked' : '' }} {{ $moved ? 'is-moved' : '' }}" wire:key="mc-{{ $key }}">
                        <div class="my-classes__when"><b>{{ $row['isToday'] ? 'Today' : $row['date']->format('D j M') }}</b><span>{{ substr($times['starts_at'], 0, 5) }}–{{ substr($times['ends_at'], 0, 5) }}</span></div>
                        <div class="my-classes__what">
                            <strong>{{ $c->name }}</strong>
                            <span>{{ $c->room?->name ?? 'No lab' }}
                                @if($moved) &middot; <b class="my-classes__moved">moved to {{ $row['day']->moved_to?->format('D j M') }}</b>
                                @elseif($row['day']?->session === 'extra') &middot; <b class="my-classes__moved">moved here from {{ $row['day']->moved_from?->format('D j M') }}</b>
                                @endif
                                @if(! $row['mine']) &middot; you cover for {{ $c->lecturer?->full_name }}
                                @elseif($row['day']?->status === 'covered') &middot; {{ $row['day']->substitute?->full_name }} covers for you
                                @elseif($row['day']?->status === 'leave') &middot; you are away, no cover: the lab manager holds the list
                                @elseif($row['scanned']) &middot; you scanned in
                                @elseif($row['day']?->status === 'here') &middot; you said you are here
                                @endif
                            </span>
                            @if($row['asked'])<p class="my-classes__ask" role="alert">You have not scanned in to this class. Are you there today?</p>@endif
                            @if($register = $row['register'])
                                <div class="my-classes__register {{ $register['total'] > 0 && $register['missing'] === [] ? 'is-full' : '' }}">
                                    @if($register['total'] === 0)
                                        <p>No students on this class list yet. The lab manager adds them under People, Classes.</p>
                                    @else
                                        <b>{{ $register['came'] }} of {{ $register['total'] }} students scanned in{{ $register['missing'] === [] ? '. Everyone came.' : '' }}</b>
                                        @if($register['missing'] !== [])
                                            <details @if(count($register['missing']) <= 8) open @endif wire:key="missing-{{ $key }}"><summary>{{ $row['ended'] ? 'Did not come' : 'Not here yet' }} ({{ count($register['missing']) }})</summary><p>{{ implode(', ', $register['missing']) }}</p></details>
                                        @endif
                                        @if($register['left'] !== [])<p>Left the lab: {{ implode(', ', $register['left']) }}</p>@endif
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="my-classes__actions">
                            @if($row['asked'])
                                <button type="button" class="apple-primary-button" wire:click="here({{ $c->id }})">I am here, I forgot to scan</button>
                            @endif
                            @if($moved)
                                @if($row['mine'])<button type="button" class="apple-filter-button" wire:click="undoMove({{ $c->id }}, '{{ $row['date']->toDateString() }}')">Undo move</button>@endif
                            @elseif($row['mine'] && in_array($row['day']?->status, ['leave', 'covered'], true))
                                @unless($row['ended'])<button type="button" class="apple-filter-button" wire:click="cancelLeave({{ $c->id }}, '{{ $row['date']->toDateString() }}')">I will teach it after all</button>@endunless
                            @elseif($row['mine'] && ! $row['scanned'] && ! $row['ended'])
                                <button type="button" class="apple-filter-button" wire:click="startLeave({{ $c->id }}, '{{ $row['date']->toDateString() }}')">{{ $row['isToday'] ? 'Not coming today' : 'Away this day' }}</button>
                                @if($row['day']?->session !== 'extra')<button type="button" class="apple-filter-button" wire:click="startMove({{ $c->id }}, '{{ $row['date']->toDateString() }}')">Move to another day</button>@endif
                            @endif
                        </div>
                        @if($leaveClassId === $c->id && $leaveDate === $row['date']->toDateString())
                            <form class="my-classes__leave" wire:submit="saveLeave">
                                <label><span>Who covers {{ $c->name }} on {{ $row['date']->format('D j M') }}?</span>
                                    <select wire:model="substituteId">
                                        <option value="">Nobody: the lab manager holds the list</option>
                                        @foreach($colleagues as $person)<option value="{{ $person->id }}">{{ $person->full_name }}</option>@endforeach
                                    </select></label>
                                <div><button type="submit" class="apple-primary-button">Save</button><button type="button" class="apple-filter-button" wire:click="closeLeave">Cancel</button></div>
                            </form>
                        @endif
                        @if($moveClassId === $c->id && $moveFrom === $row['date']->toDateString())
                            <form class="my-classes__leave my-classes__move" wire:submit="saveMove">
                                <span>Move {{ $c->name }} from {{ $row['date']->format('D j M') }} to:</span>
                                <div class="my-classes__move-fields">
                                    <label><span>New date</span><input type="date" wire:model="moveTo" min="{{ $today->toDateString() }}"></label>
                                    <label><span>Starts</span><input type="time" wire:model="moveStart"></label>
                                    <label><span>Ends</span><input type="time" wire:model="moveEnd"></label>
                                </div>
                                @error('moveTo')<p class="my-classes__ask" role="alert">{{ $message }}</p>@enderror
                                @error('moveEnd')<p class="my-classes__ask" role="alert">{{ $message }}</p>@enderror
                                <div><button type="submit" class="apple-primary-button">Move class</button><button type="button" class="apple-filter-button" wire:click="closeMove">Cancel</button></div>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    <p class="my-classes__note">A colleague can also take over at the lab door: if you have not scanned in, they scan and press "I am covering". You and the lab manager are told on Telegram.</p>
</div>
