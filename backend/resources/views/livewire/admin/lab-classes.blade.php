<div class="apple-collection-page classes-page">
    <header class="apple-page-header"><div><h1>Classes</h1><p>During a fire, each lecturer ticks off their class at the assembly point.</p></div>
        <button type="button" class="apple-primary-button" wire:click="create"><i data-lucide="plus"></i>Add class</button></header>
    <x-admin.section-tabs label="People sections" :tabs="\App\Support\AdminNavigation::subTabs('People', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success" role="status"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    <section id="timetable" class="apple-data-card classes-import">
        <div><h2>Upload the school timetable</h2><p>One row per weekly class: Class, Lab, Day, Start, End, Lecturer (email or staff ID), Students (emails or IDs, separated by ;). Uploading a new version updates the same classes. Lecturers go on the duty roster for the hours they teach.</p></div>
        <form wire:submit="importTimetable">
            <input type="file" wire:model="timetable" accept=".xlsx,.csv" aria-label="Timetable file">
            <button type="submit" class="apple-primary-button" wire:loading.attr="disabled" wire:target="timetable,importTimetable"><i data-lucide="upload"></i>Upload timetable</button>
            <button type="button" class="apple-filter-button" wire:click="downloadExample"><i data-lucide="download"></i>Example file</button>
        </form>
        @error('timetable')<p class="classes-import__error" role="alert">{{ $message }}</p>@enderror
        @if($importProblems)
            <ul class="classes-import__problems" role="status">@foreach($importProblems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        @endif
    </section>

    <section class="apple-data-card">
        @if($classes->isEmpty())
            <p class="apple-empty-state">No classes yet. Add one so lecturers get their class list during a fire.</p>
        @else
            <div class="apple-table-scroll"><table class="apple-data-table">
                <thead><tr><th>Class</th><th>When</th><th>Lab</th><th>Lecturer</th><th>Today</th><th>Students</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach($classes as $class)
                        <tr wire:key="class-{{ $class->id }}">
                            <td><b>{{ $class->name }}</b></td>
                            <td>{{ $class->timeLabel() }}</td>
                            <td>{{ $class->room?->name ?? 'Removed' }}</td>
                            <td>{{ $class->lecturer?->full_name ?? 'Not set' }}</td>
                            <td>@if($class->weekday !== $todayWeekday)<span class="classes-today">Not today</span>
                                @elseif($class->today?->status === 'covered')<span class="classes-today is-cover">{{ $class->teacher?->full_name }} covers</span>
                                @elseif($class->today?->status === 'leave')<span class="classes-today is-warn">Lecturer away, no cover</span>
                                @elseif($class->teacher_here)<span class="classes-today is-cover">Lecturer is here</span>
                                @elseif($class->today?->escalated_at)<span class="classes-today is-warn">Lecturer not in, no answer</span>
                                @elseif($class->today?->asked_at)<span class="classes-today is-cover">Lecturer asked if they came</span>
                                @else<span class="classes-today">As timetabled</span>@endif</td>
                            <td>{{ $class->students_count }}</td>
                            <td class="classes-actions">
                                <button type="button" class="apple-filter-button" wire:click="edit({{ $class->id }})" aria-label="Edit {{ $class->name }}"><i data-lucide="pencil"></i>Edit</button>
                                <button type="button" class="apple-filter-button" wire:click="delete({{ $class->id }})" wire:confirm="Remove {{ $class->name }}? The students keep their accounts." aria-label="Remove {{ $class->name }}"><i data-lucide="trash-2"></i></button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    @if($showForm)
        <div class="apple-drawer-backdrop"><aside class="apple-drawer" role="dialog" aria-modal="true" aria-label="{{ $editingId ? 'Edit class' : 'Add class' }}">
            <header><h2>{{ $editingId ? 'Edit class' : 'Add class' }}</h2><button type="button" class="apple-filter-button" wire:click="$set('showForm', false)" aria-label="Close"><i data-lucide="x"></i></button></header>
            <form wire:submit="save">
                <label>Name<input wire:model="name" maxlength="120" placeholder="CHM101 Organic Lab">@error('name')<small>{{ $message }}</small>@enderror</label>
                <label>Lab<select wire:model="roomId"><option value="">Choose a lab</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->name }}@if($room->room_code) ({{ $room->room_code }})@endif</option>@endforeach</select>@error('roomId')<small>{{ $message }}</small>@enderror</label>
                <label>Lecturer<select wire:model="lecturerId"><option value="">Not set</option>@foreach($lecturers as $lecturer)<option value="{{ $lecturer->id }}">{{ $lecturer->full_name }}</option>@endforeach</select>@error('lecturerId')<small>{{ $message }}</small>@enderror</label>
                <label>Day<select wire:model="weekday">@foreach($weekdays as $number => $day)<option value="{{ $number }}">{{ $day }}</option>@endforeach</select></label>
                <div class="classes-times">
                    <label>Starts<input wire:model="startsAt" type="time">@error('startsAt')<small>{{ $message }}</small>@enderror</label>
                    <label>Ends<input wire:model="endsAt" type="time">@error('endsAt')<small>{{ $message }}</small>@enderror</label>
                </div>
                <fieldset class="classes-students">
                    <legend>Students ({{ count($studentIds) }})</legend>
                    <input wire:model.live.debounce.300ms="studentSearch" type="search" placeholder="Find a student" aria-label="Find a student">
                    <div class="classes-student-list">
                        @forelse($students as $student)
                            <label wire:key="student-{{ $student->id }}"><input type="checkbox" wire:model="studentIds" value="{{ $student->id }}">{{ $student->full_name }}@if($student->staff_id) <small>{{ $student->staff_id }}</small>@endif</label>
                        @empty
                            <p class="apple-empty-state">No student accounts. Add people with the Student role first.</p>
                        @endforelse
                    </div>
                </fieldset>
                <div><button class="apple-filter-button" type="button" wire:click="$set('showForm', false)">Cancel</button><button type="submit" class="apple-primary-button">Save class</button></div>
            </form>
        </aside></div>
    @endif
</div>
