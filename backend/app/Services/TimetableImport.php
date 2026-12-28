<?php

namespace App\Services;

use App\Models\Area;
use App\Models\LabClass;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Turns the school's timetable (one row per weekly class) into classes. Columns, in any order, by their header:
 * Class, Lab, Day, Start, End, Lecturer (email or staff ID) and Students (emails or student IDs, separated by ; or ,).
 * The same class, lab, day and start time again updates that class, so the lab manager can upload a new version.
 */
class TimetableImport
{
    private const HEADERS = [
        'class' => ['class', 'course', 'subject', 'class name', 'course code'],
        'lab' => ['lab', 'room', 'venue', 'location', 'lab code', 'room code'],
        'day' => ['day', 'weekday'],
        'start' => ['start', 'start time', 'from', 'time start'],
        'end' => ['end', 'end time', 'to', 'time end'],
        'lecturer' => ['lecturer', 'lecturer email', 'teacher', 'staff', 'lecturer id'],
        'students' => ['students', 'student emails', 'student ids', 'student'],
    ];

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  list<list<string>>  $rows  the header row first
     * @return array{created: int, updated: int, problems: list<string>}
     */
    public function import(array $rows, User $by): array
    {
        $result = ['created' => 0, 'updated' => 0, 'problems' => []];
        $rows = array_values(array_filter($rows, fn (array $row) => implode('', $row) !== ''));
        if ($rows === []) {
            $result['problems'][] = 'The file is empty.';

            return $result;
        }
        $columns = $this->columns(array_shift($rows));
        $missing = array_diff(['class', 'lab', 'day', 'start', 'end'], array_keys($columns));
        if ($missing !== []) {
            $result['problems'][] = 'The first row needs these column names: '.implode(', ', array_map('ucfirst', $missing)).'. Download the example to see the layout.';

            return $result;
        }
        $rooms = Area::query()->inUse()->get(['id', 'name', 'room_code', 'code']);
        foreach ($rows as $index => $row) {
            $line = 'Row '.($index + 2);
            $cell = fn (string $key) => trim((string) ($row[$columns[$key] ?? -1] ?? ''));
            $name = $cell('class');
            $room = $this->room($rooms, $cell('lab'));
            $weekday = $this->weekday($cell('day'));
            $start = $this->time($cell('start'));
            $end = $this->time($cell('end'));
            if ($name === '' || ! $room || ! $weekday || ! $start || ! $end || $end <= $start) {
                $result['problems'][] = $line.' skipped: '.match (true) {
                    $name === '' => 'no class name.',
                    ! $room => 'no lab called "'.$cell('lab').'".',
                    ! $weekday => '"'.$cell('day').'" is not a day.',
                    ! $start || ! $end => 'the start or end time is not a time.',
                    default => 'it ends before it starts.',
                };

                continue;
            }
            $lecturer = null;
            if (($who = $cell('lecturer')) !== '') {
                $lecturer = $this->person($who);
                if (! $lecturer) {
                    $result['problems'][] = "{$line} ({$name}): no account for lecturer \"{$who}\". Saved without a lecturer.";
                }
            }
            $students = collect(preg_split('/[;,\n]+/', $cell('students')) ?: [])->map(fn ($value) => trim($value))->filter()->values();
            $found = $students->map(fn (string $who) => $this->person($who));
            $unknown = $students->filter(fn ($who, $i) => $found[$i] === null)->values();
            if ($unknown->isNotEmpty()) {
                $result['problems'][] = "{$line} ({$name}): no account for ".$unknown->take(5)->map(fn ($who) => '"'.$who.'"')->join(', ').($unknown->count() > 5 ? ' and '.($unknown->count() - 5).' more' : '').'.';
            }
            $class = LabClass::query()->firstOrNew(['name' => $name, 'area_id' => $room->id, 'weekday' => $weekday, 'starts_at' => $start]);
            $result[$class->exists ? 'updated' : 'created']++;
            $class->fill(['ends_at' => $end, 'lecturer_id' => $lecturer?->id ?? ($cell('lecturer') === '' ? $class->lecturer_id : null), 'is_active' => true])->save();
            $class->students()->sync($found->filter()->pluck('id')->unique()->all());
        }
        $this->activity->record('class.timetable_imported', $by, ['created' => $result['created'], 'updated' => $result['updated'], 'problems' => count($result['problems'])], $by);

        return $result;
    }

    /** @return array<string, int> */
    private function columns(array $header): array
    {
        $columns = [];
        foreach ($header as $index => $title) {
            $title = Str::lower(trim(preg_replace('/\s+/', ' ', (string) $title)));
            foreach (self::HEADERS as $key => $names) {
                if (! isset($columns[$key]) && in_array($title, $names, true)) {
                    $columns[$key] = $index;
                }
            }
        }

        return $columns;
    }

    private function room($rooms, string $value): ?Area
    {
        $value = Str::lower(trim($value));

        return $value === '' ? null : $rooms->first(fn (Area $room) => in_array($value, array_map(fn ($v) => Str::lower((string) $v), [$room->name, $room->room_code, $room->code]), true));
    }

    private function weekday(string $value): ?int
    {
        $value = Str::lower(trim($value));
        if (ctype_digit($value) && (int) $value >= 1 && (int) $value <= 7) {
            return (int) $value;
        }
        foreach (LabClass::WEEKDAYS as $number => $day) {
            if ($value !== '' && (Str::startsWith(Str::lower($day), $value) && strlen($value) >= 3)) {
                return $number;
            }
        }

        return null;
    }

    /** "9:00", "09:00", "2:30 PM", "1430" or Excel's fraction of a day ("0.375") → "09:00:00" */
    private function time(string $value): ?string
    {
        $value = trim($value);
        if (is_numeric($value) && (float) $value > 0 && (float) $value < 1) {
            $minutes = (int) round((float) $value * 1440);

            return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
        }
        if (preg_match('/^(\d{1,2})(\d{2})$/', $value, $m)) {
            $value = $m[1].':'.$m[2];
        }
        if (! preg_match('/^(\d{1,2})[:.](\d{2})(?::\d{2})?\s*([ap]\.?m\.?)?$/i', $value, $m)) {
            return null;
        }
        $hour = (int) $m[1];
        $suffix = isset($m[3]) ? Str::lower(str_replace('.', '', $m[3])) : null;
        if ($suffix === 'pm' && $hour < 12) {
            $hour += 12;
        } elseif ($suffix === 'am' && $hour === 12) {
            $hour = 0;
        }

        return $hour < 24 && (int) $m[2] < 60 ? sprintf('%02d:%02d:00', $hour, (int) $m[2]) : null;
    }

    private function person(string $who): ?User
    {
        return User::query()->where('email', $who)->orWhere('staff_id', $who)->first();
    }
}
