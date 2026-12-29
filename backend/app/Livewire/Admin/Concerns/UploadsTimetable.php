<?php

namespace App\Livewire\Admin\Concerns;

use App\Services\RosterFromClasses;
use App\Services\TimetableImport;
use App\Support\SpreadsheetRows;
use Livewire\WithFileUploads;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One timetable upload for the Classes page and the Duty roster: it saves the classes and puts their lecturers on duty. */
trait UploadsTimetable
{
    use WithFileUploads;

    /** The school's timetable, .xlsx or .csv. */
    public $timetable = null;

    /** @var list<string> */
    public array $importProblems = [];

    public function importTimetable(TimetableImport $import, RosterFromClasses $roster): void
    {
        abort_unless(auth()->user()?->hasPermission('class.manage'), 403);
        $this->validate(['timetable' => ['required', 'file', 'max:5120', 'extensions:xlsx,csv']], [
            'timetable.extensions' => 'Upload the timetable as an Excel (.xlsx) or CSV file.',
        ]);
        $this->importProblems = [];
        // The upload may sit on a storage disk, so read it through a local copy.
        $copy = tempnam(sys_get_temp_dir(), 'timetable');
        try {
            file_put_contents($copy, $this->timetable->get());
            $rows = SpreadsheetRows::read($copy, $this->timetable->getClientOriginalExtension());
        } catch (RuntimeException $problem) {
            $this->addError('timetable', $problem->getMessage());

            return;
        } finally {
            @unlink($copy);
        }
        $result = $import->import($rows, auth()->user());
        $this->importProblems = $result['problems'];
        $this->timetable = null;
        $saved = $result['created'] + $result['updated'] > 0;
        if ($saved && ! $result['problems'] && property_exists($this, 'showUpload')) {
            $this->showUpload = false;
        }
        // The same lecturers go on the duty roster now, instead of tomorrow morning.
        $shifts = $saved ? $roster->fill() : 0;
        $this->successMessage = ! $saved
            ? null
            : "Timetable uploaded: {$result['created']} new ".str('class')->plural($result['created']).", {$result['updated']} updated. Duty roster: {$shifts} new ".str('shift')->plural($shifts).' in the next '.RosterFromClasses::DAYS.' days.'.($result['problems'] ? ' '.count($result['problems']).' '.str('row')->plural(count($result['problems'])).' need a look below.' : '');
    }

    /** An example the lab manager can fill in, in the layout the upload reads. */
    public function downloadExample(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Class', 'Lab', 'Day', 'Start', 'End', 'Lecturer', 'Students'], escape: '\\');
            fputcsv($out, ['CHM101 Organic Lab', 'Chemistry Lab', 'Monday', '09:00', '11:00', 'lecturer@school.edu.my', 'student1@school.edu.my; student2@school.edu.my'], escape: '\\');
            fputcsv($out, ['PHY201 Optics', 'Physics Lab', 'Wednesday', '14:00', '16:00', 'S1234', 'B2201; B2202; B2203'], escape: '\\');
            fclose($out);
        }, 'timetable-example.csv', ['Content-Type' => 'text/csv']);
    }
}
