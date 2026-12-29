<?php

namespace App\Livewire\Admin;

use App\Livewire\Admin\Concerns\UploadsTimetable;
use App\Models\Area;
use App\Models\LabClass;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ClassCoverService;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/** Classes: who teaches which lab when, and which students are in it. During a fire the lecturer ticks them off. */
class LabClasses extends Component
{
    use UploadsTimetable;

    public ?int $editingId = null;

    public string $name = '';

    public ?int $roomId = null;

    public ?int $lecturerId = null;

    public int $weekday = 1;

    public string $startsAt = '09:00';

    public string $endsAt = '11:00';

    /** @var list<int|string> */
    public array $studentIds = [];

    public string $studentSearch = '';

    public bool $showForm = false;

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('class.manage'), 403);
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $class = LabClass::query()->with('students')->findOrFail($id);
        $this->editingId = $class->id;
        $this->name = $class->name;
        $this->roomId = $class->area_id;
        $this->lecturerId = $class->lecturer_id;
        $this->weekday = (int) $class->weekday;
        $this->startsAt = substr((string) $class->starts_at, 0, 5);
        $this->endsAt = substr((string) $class->ends_at, 0, 5);
        $this->studentIds = $class->students->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->showForm = true;
        $this->successMessage = null;
    }

    public function save(ActivityLogger $logger): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'roomId' => ['required', 'exists:areas,id'],
            'lecturerId' => ['nullable', 'exists:users,id'],
            'weekday' => ['required', Rule::in(array_keys(LabClass::WEEKDAYS))],
            'startsAt' => ['required', 'date_format:H:i'],
            'endsAt' => ['required', 'date_format:H:i', 'after:startsAt'],
            'studentIds' => ['array'],
            'studentIds.*' => ['integer', 'exists:users,id'],
        ], ['endsAt.after' => 'The class must end after it starts.'], ['roomId' => 'lab', 'lecturerId' => 'lecturer', 'startsAt' => 'start', 'endsAt' => 'end']);
        $values = [
            'name' => trim($data['name']), 'area_id' => $data['roomId'], 'lecturer_id' => $data['lecturerId'] ?: null,
            'weekday' => $data['weekday'], 'starts_at' => $data['startsAt'], 'ends_at' => $data['endsAt'], 'is_active' => true,
        ];
        $class = $this->editingId ? tap(LabClass::query()->findOrFail($this->editingId))->update($values) : LabClass::query()->create($values);
        $class->students()->sync(array_map('intval', $data['studentIds']));
        $logger->record($this->editingId ? 'class.updated' : 'class.created', $class, ['students' => count($data['studentIds'])]);
        $this->successMessage = 'Saved '.$class->name.'.';
        $this->showForm = false;
        $this->resetForm();
    }

    public function delete(int $id, ActivityLogger $logger): void
    {
        $class = LabClass::query()->findOrFail($id);
        $logger->record('class.deleted', $class, ['name' => $class->name]);
        $class->delete();
        $this->successMessage = 'Removed '.$class->name.'.';
    }

    public function render(): View
    {
        $words = trim($this->studentSearch);

        return view('livewire.admin.lab-classes', [
            'classes' => app(ClassCoverService::class)->withTeachers(LabClass::query()->with(['room', 'lecturer'])->withCount('students')->orderBy('weekday')->orderBy('starts_at')->get()),
            'todayWeekday' => ClassCoverService::today()->isoWeekday(),
            'rooms' => Area::query()->inUse()->orderBy('name')->get(['id', 'name', 'room_code']),
            'lecturers' => User::query()->where('user_status', 'Active')->whereHas('role', fn ($role) => $role->whereIn('role_name', ['Lecturer', 'Lab Manager', 'Admin']))->orderBy('full_name')->get(['id', 'full_name']),
            'students' => User::query()->where('user_status', 'Active')->whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
                ->when($words !== '', fn ($query) => $query->where(fn ($match) => $match->where('full_name', 'like', "%{$words}%")->orWhere('staff_id', 'like', "%{$words}%")))
                ->orderBy('full_name')->limit(200)->get(['id', 'full_name', 'staff_id']),
            'weekdays' => LabClass::WEEKDAYS,
        ]);
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'roomId', 'lecturerId', 'studentIds', 'studentSearch');
        $this->weekday = 1;
        $this->startsAt = '09:00';
        $this->endsAt = '11:00';
        $this->resetValidation();
    }
}
