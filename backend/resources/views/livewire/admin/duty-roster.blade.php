<div class="apple-roster-page" wire:poll.60s>
    <header class="apple-page-header"><div><h1>Duty roster</h1><p>{{ $viewMode === 'week' ? $weekStart->format('F j').' - '.$weekStart->copy()->addDays(6)->format($weekStart->isSameMonth($weekStart->copy()->addDays(6)) ? 'j, Y' : 'F j, Y') : ($viewMode === 'list' && $pickedDate !== '' ? $periodStart->format('D, j M Y') : $month->format('F Y')) }} <span class="apple-roster-today">Today: {{ $today->format('D, j M Y') }}</span></p></div><div class="apple-header-actions"><label class="admin-date-field apple-roster-date">Go to date<input type="date" value="{{ $pickedDate }}" wire:change="goToDate($event.target.value)"></label><button class="apple-filter-button" wire:click="previousPeriod" type="button"><i data-lucide="chevron-left"></i>Previous</button><button class="apple-filter-button" wire:click="goToCurrentPeriod" type="button">Today</button><button class="apple-filter-button" wire:click="nextPeriod" type="button">Next<i data-lucide="chevron-right"></i></button>@if(auth()->user()?->hasPermission('class.manage'))<button class="apple-filter-button {{ $showUpload ? 'is-active' : '' }}" wire:click="$toggle('showUpload')" type="button" aria-expanded="{{ $showUpload ? 'true' : 'false' }}"><i data-lucide="upload"></i>Upload timetable</button>@endif<button class="apple-primary-button" wire:click="openForm" type="button" data-help="assign-personnel"><i data-lucide="plus"></i>Assign Personnel</button></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @if($showUpload && auth()->user()?->hasPermission('class.manage'))@include('livewire.admin.partials.timetable-upload')@endif
    @php($withoutTelegram = collect($rosters instanceof \Illuminate\Pagination\AbstractPaginator ? $rosters->items() : $rosters)->pluck('user')->filter()->unique('id')->reject(fn ($person) => $telegramUserIds->contains($person->id)))
    @if($withoutTelegram->isNotEmpty())
        <x-admin.next-step tone="warning" icon="send" :title="$withoutTelegram->count().' '.str('person')->plural($withoutTelegram->count()).' on this roster will not get Telegram alerts'" :action-url="auth()->user()?->hasPermission('settings.manage') ? route('admin.notifications') : null" action-label="Add their Telegram">{{ $withoutTelegram->pluck('full_name')->join(', ', ' and ') }} {{ $withoutTelegram->count() === 1 ? 'has' : 'have' }} no Telegram chat linked in Notifications, so a fire during their shift reaches them only in the app.</x-admin.next-step>
    @endif
    <div class="roster-view-toolbar admin-toolbar">
        <div class="asset-view-switcher" role="group" aria-label="Roster view" data-help="roster-views"><button type="button" wire:click="$set('viewMode', 'week')" class="{{ $viewMode === 'week' ? 'is-active' : '' }}"><i data-lucide="calendar-days"></i>Week</button><button type="button" wire:click="$set('viewMode', 'month')" class="{{ $viewMode === 'month' ? 'is-active' : '' }}"><i data-lucide="calendar-range"></i>Month</button><button type="button" wire:click="$set('viewMode', 'list')" class="{{ $viewMode === 'list' ? 'is-active' : '' }}"><i data-lucide="list"></i>List</button></div>
        @if($viewMode === 'list')<label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search personnel..."></label><select class="apple-filter-select" wire:model.live="status" aria-label="Roster status"><option value="All">All statuses</option><option>Scheduled</option><option>Inactive</option></select>@endif
    </div>
    @if($viewMode === 'week')
    <section id="roster" class="apple-roster-board">
        <div class="apple-roster-times"><span></span><span>08:00</span><span>12:00</span><span>16:00</span><span>20:00</span><span>00:00</span></div>
        <div class="apple-roster-days">
            @for($offset = 0; $offset < 7; $offset++)
                @php($day = $weekStart->copy()->addDays($offset))
                <article class="{{ $day->isToday() ? 'is-today' : '' }} {{ $day->toDateString() === $pickedDate ? 'is-picked' : '' }}"><header>{{ $day->format('D j') }}</header><div class="apple-roster-day">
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
                            <small>{{ $roster->timeLabel() }}</small>
                            <small>{{ $roster->building?->name ?? 'All buildings' }}</small>
                        </div>
                    @endforeach
                </div></article>
            @endfor
        </div>
    </section>
    @elseif($viewMode === 'month')
        @php($gridStart = $month->copy()->startOfMonth()->startOfWeek())
        <section class="apple-roster-month">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday)<strong>{{ $weekday }}</strong>@endforeach
            @for($offset = 0; $offset < 42; $offset++)
                @php($day = $gridStart->copy()->addDays($offset))
                <article class="{{ $day->month !== $month->month ? 'is-outside' : '' }} {{ $day->isToday() ? 'is-today' : '' }} {{ $day->toDateString() === $pickedDate ? 'is-picked' : '' }}">
                    <header>{{ $day->day }}</header>
                    @foreach($rosters->filter(fn ($roster) => $roster->shift_date->isSameDay($day)) as $roster)
                        @php($personnelName = $roster->user?->full_name ?? 'Unknown personnel')
                        <button type="button" wire:click="edit({{ $roster->id }})" title="Edit shift"><b>{{ $personnelName }}</b><small>{{ \Carbon\Carbon::parse($roster->start_time)->format('H:i') }}{{ $roster->isOvernight() ? ' (night)' : '' }}</small></button>
                    @endforeach
                </article>
            @endfor
        </section>
    @else
        <section class="apple-data-card apple-roster-list">
            <div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Date</th><th>Personnel</th><th>Shift</th><th>Building</th><th>Status</th><th>Actions</th></tr></thead><tbody>
                @forelse($rosters as $roster)
                    @php($personnelName = $roster->user?->full_name ?? 'Unknown personnel')
                    <tr><td data-label="Date">{{ $roster->shift_date->format('d M Y') }}</td><td data-label="Personnel"><b>{{ $personnelName }}</b></td><td data-label="Shift">{{ $roster->timeLabel() }}</td><td data-label="Building">{{ $roster->building?->name ?? 'All buildings' }}</td><td data-label="Status"><span class="apple-table-status {{ $roster->roster_status === 'Scheduled' ? 'is-ok' : 'is-risk' }}">{{ $roster->display_status }}</span></td><td data-label="Actions"><div class="admin-actions"><button class="admin-icon-button" wire:click="edit({{ $roster->id }})" type="button" aria-label="Edit shift for {{ $personnelName }}" title="Edit shift"><i data-lucide="pencil"></i></button>@if($roster->roster_status !== 'Inactive')<button class="admin-icon-button is-danger" wire:click="cancel({{ $roster->id }})" wire:confirm="Cancel this shift?" type="button" aria-label="Cancel shift for {{ $personnelName }}" title="Cancel shift"><i data-lucide="calendar-x"></i></button>@endif</div></td></tr>
                @empty
                    <tr><td colspan="6" class="apple-empty-state">{{ $pickedDate !== '' ? 'Nobody is on duty on this day.' : 'No shifts match this period and filter.' }}</td></tr>
                @endforelse
            </tbody></table></div>
            <footer>{{ $rosters->links() }}</footer>
        </section>
    @endif
    @if($showForm)
        <div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>{{ $editingRosterId ? 'Edit Shift' : 'Assign Personnel' }}</h2><p>Choose an active duty officer and define the shift coverage.</p></div><button type="button" wire:click="$set('showForm', false)" aria-label="Close assignment form"><i data-lucide="x"></i></button></header>
            <form wire:submit="save"><label>Duty Personnel<select wire:model="userId"><option value="">Select personnel</option>@foreach($personnel as $person)<option value="{{ $person->id }}">{{ $person->full_name }}{{ $person->phone_number ? ' / '.$person->phone_number : '' }}{{ $telegramUserIds->contains($person->id) ? '' : ' (no Telegram)' }}</option>@endforeach</select>@error('userId')<small>{{ $message }}</small>@enderror</label>@if($personnel->isEmpty())<p class="apple-form-notice">No active Duty Personnel accounts are available. Create or activate one under Users &amp; Roles first.</p>@endif<label>Building<select wire:model="buildingId"><option value="">All buildings</option>@foreach($buildings as $building)<option value="{{ $building->id }}">{{ $building->name }}</option>@endforeach</select><span class="alert-analytics__muted">Telegram alerts from a building go to staff on duty for that building or for all buildings.</span>@error('buildingId')<small>{{ $message }}</small>@enderror</label><label>{{ $editingRosterId ? 'Shift Date' : 'First Shift Date' }}<input wire:model="shiftDate" type="date">@error('shiftDate')<small>{{ $message }}</small>@enderror</label><div class="apple-form-grid"><label>Start Time<input wire:model="startTime" type="time">@error('startTime')<small>{{ $message }}</small>@enderror</label><label>End Time<input wire:model="endTime" type="time">@error('endTime')<small>{{ $message }}</small>@enderror</label></div><p class="alert-analytics__muted">For a night shift, enter an end time earlier than the start time, such as 22:00 to 06:00. The shift then ends the next morning.</p>@unless($editingRosterId)<div class="apple-form-grid"><label>Repeat<select wire:model.live="repeat">@foreach(\App\Livewire\Admin\DutyRoster::REPEATS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>@error('repeat')<small>{{ $message }}</small>@enderror</label>@if($repeat !== 'none')<label>Until<input wire:model="repeatUntil" type="date">@error('repeatUntil')<small>{{ $message }}</small>@enderror</label>@endif</div>@endunless<label>Status<select wire:model="rosterStatus"><option>Scheduled</option><option>Inactive</option></select>@error('rosterStatus')<small>{{ $message }}</small>@enderror</label><div><button type="button" class="apple-filter-button" wire:click="$set('showForm', false)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ $editingRosterId ? 'Save Changes' : 'Assign Shift' }}</span><span wire:loading wire:target="save">Saving...</span></button></div></form>
        </aside></div>
    @endif
</div>
