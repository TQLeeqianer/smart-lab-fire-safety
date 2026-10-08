<div class="apple-roster-page" wire:poll.60s>
    <header class="apple-page-header"><div><h1>Duty Roster</h1><p>{{ $weekStart->format('F j') }} - {{ $weekStart->copy()->addDays(6)->format('j, Y') }} <span class="apple-roster-today">Today: {{ $today->format('D, j M Y') }}</span></p></div><div class="apple-header-actions"><button class="apple-filter-button" wire:click="previousWeek" type="button"><i data-lucide="chevron-left"></i>Previous</button><button class="apple-filter-button" wire:click="goToCurrentWeek" type="button">Today</button><button class="apple-filter-button" wire:click="nextWeek" type="button">Next<i data-lucide="chevron-right"></i></button><button class="apple-primary-button" wire:click="openForm" type="button"><i data-lucide="plus"></i>Assign Personnel</button></div></header>
    <section id="roster" class="apple-roster-board">
        <div class="apple-roster-times"><span></span><span>08:00</span><span>12:00</span><span>16:00</span><span>20:00</span><span>00:00</span></div>
        <div class="apple-roster-days">
            @for($offset = 0; $offset < 7; $offset++)
                @php($day = $weekStart->copy()->addDays($offset))
                <article class="{{ $day->isToday() ? 'is-today' : '' }}"><header>{{ $day->format('D j') }}</header><div class="apple-roster-day">
                    @foreach($rosters->filter(fn ($roster) => $roster->shift_date->isSameDay($day)) as $roster)
                        @php($personnelName = $roster->user?->full_name ?? 'Unknown personnel')
                        <div class="apple-shift-card is-{{ strtolower($roster->display_status) }}">
                            <div class="apple-shift-card__header">
                                <span>{{ $roster->display_status }}</span>
                                <div class="apple-shift-actions">
                                    <button class="apple-shift-action apple-shift-action--edit" wire:click="edit({{ $roster->id }})" type="button" aria-label="Edit shift for {{ $personnelName }}" title="Edit shift">
                                        <i data-lucide="pencil"></i>
                                    </button>
                                    @if($roster->roster_status !== 'Inactive')
                                        <button class="apple-shift-action apple-shift-action--cancel" wire:click="cancel({{ $roster->id }})" wire:confirm="Cancel this shift?" type="button" aria-label="Cancel shift for {{ $personnelName }}" title="Cancel shift">
                                            <i data-lucide="calendar-x"></i>
                                        </button>
                                    @endif
                                </div>
                            </div>
                            <strong>{{ $personnelName }}</strong>
                            <small>{{ \Carbon\Carbon::parse($roster->start_time)->format('H:i') }} - {{ \Carbon\Carbon::parse($roster->end_time)->format('H:i') }}</small>
                        </div>
                    @endforeach
                </div></article>
            @endfor
        </div>
    </section>
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @if($showForm)
        <div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>{{ $editingRosterId ? 'Edit Shift' : 'Assign Personnel' }}</h2><p>Choose an active duty officer and define the shift coverage.</p></div><button type="button" wire:click="$set('showForm', false)" aria-label="Close assignment form"><i data-lucide="x"></i></button></header>
            <form wire:submit="save"><label>Duty Personnel<select wire:model="userId"><option value="">Select personnel</option>@foreach($personnel as $person)<option value="{{ $person->id }}">{{ $person->full_name }}{{ $person->phone_number ? ' / '.$person->phone_number : '' }}</option>@endforeach</select>@error('userId')<small>{{ $message }}</small>@enderror</label>@if($personnel->isEmpty())<p class="apple-form-notice">No active Duty Personnel accounts are available. Create or activate one under Users &amp; Roles first.</p>@endif<label>Shift Date<input wire:model="shiftDate" type="date">@error('shiftDate')<small>{{ $message }}</small>@enderror</label><div class="apple-form-grid"><label>Start Time<input wire:model="startTime" type="time">@error('startTime')<small>{{ $message }}</small>@enderror</label><label>End Time<input wire:model="endTime" type="time">@error('endTime')<small>{{ $message }}</small>@enderror</label></div><label>Status<select wire:model="rosterStatus"><option>Scheduled</option><option>Inactive</option></select>@error('rosterStatus')<small>{{ $message }}</small>@enderror</label><div><button type="button" class="apple-filter-button" wire:click="$set('showForm', false)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ $editingRosterId ? 'Save Changes' : 'Assign Shift' }}</span><span wire:loading wire:target="save">Saving...</span></button></div></form>
        </aside></div>
    @endif
</div>
