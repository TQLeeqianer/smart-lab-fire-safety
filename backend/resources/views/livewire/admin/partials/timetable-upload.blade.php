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
