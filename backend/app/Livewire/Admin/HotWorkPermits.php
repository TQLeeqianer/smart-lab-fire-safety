<?php

namespace App\Livewire\Admin;

use App\Models\Area;
use App\Models\HotWorkPermit;
use App\Services\HotWorkService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

/** Hot work permits: issue one before welding or other flame work, then watch for fire after it and sign off. */
class HotWorkPermits extends Component
{
    public ?int $roomId = null;

    public string $work = '';

    public string $doneBy = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public int $fireWatch = 30;

    /** @var array<string, bool> */
    public array $precautions = [];

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.view'), 403);
        $this->resetForm();
    }

    public function issue(HotWorkService $hotWork): void
    {
        abort_unless(auth()->user()->hasPermission('alert.acknowledge'), 403);
        $this->validate([
            'roomId' => ['required', 'exists:areas,id'],
            'work' => ['required', 'string', 'max:160'],
            'doneBy' => ['required', 'string', 'max:120'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            'fireWatch' => ['required', Rule::in(HotWorkService::FIRE_WATCH_CHOICES)],
            ...collect(HotWorkService::PRECAUTIONS)->mapWithKeys(fn ($label, $key) => ["precautions.$key" => ['accepted']])->all(),
        ], [
            'roomId.required' => 'Choose the room.',
            'work.required' => 'Say what work will be done, for example Welding a bench frame.',
            'doneBy.required' => 'Name who will do the work.',
            'endsAt.after' => 'The work must end after it starts.',
            'precautions.*.accepted' => 'Every precaution must be in place before the permit is issued.',
        ]);
        $timezone = config('app.operational_timezone');
        $start = Carbon::parse($this->startsAt, $timezone)->utc();
        $end = Carbon::parse($this->endsAt, $timezone)->utc();
        if ($start->diffInHours($end) > 12) {
            $this->addError('endsAt', 'A permit covers one shift at most (12 hours). Issue a new one for the next day.');

            return;
        }
        $permit = $hotWork->issue(Area::query()->findOrFail($this->roomId), [
            'work' => trim($this->work), 'done_by' => trim($this->doneBy), 'starts_at' => $start, 'ends_at' => $end, 'fire_watch_minutes' => $this->fireWatch,
        ], auth()->user());
        $this->resetForm();
        $this->successMessage = 'Permit issued for '.$permit->room->name.'. Print it and keep it at the work area.';
    }

    public function finish(int $id, HotWorkService $hotWork): void
    {
        abort_unless(auth()->user()->hasPermission('alert.acknowledge'), 403);
        $permit = HotWorkPermit::query()->findOrFail($id);
        $hotWork->finish($permit, auth()->user());
        $this->successMessage = 'Work finished. Keep watching the area for fire until '.$permit->fresh()->watchEndsAt()->local()->format('H:i').'.';
    }

    public function cancel(int $id, HotWorkService $hotWork): void
    {
        abort_unless(auth()->user()->hasPermission('alert.acknowledge'), 403);
        $hotWork->cancel(HotWorkPermit::query()->findOrFail($id), auth()->user());
        $this->successMessage = 'Permit cancelled.';
    }

    public function signOff(int $id, HotWorkService $hotWork): void
    {
        abort_unless(auth()->user()->hasPermission('alert.acknowledge'), 403);
        $hotWork->signOff(HotWorkPermit::query()->findOrFail($id), auth()->user());
        $this->successMessage = 'Fire watch signed off. The permit is closed.';
    }

    private function resetForm(): void
    {
        $now = now()->local();
        $start = $now->copy()->addMinutes(15 - $now->minute % 15)->second(0);
        $this->roomId = null;
        $this->work = '';
        $this->doneBy = '';
        $this->startsAt = $start->format('Y-m-d\TH:i');
        $this->endsAt = $start->copy()->addHours(2)->format('Y-m-d\TH:i');
        $this->fireWatch = 30;
        $this->precautions = array_fill_keys(array_keys(HotWorkService::PRECAUTIONS), false);
        $this->resetValidation();
    }

    public function render(): View
    {
        $permits = HotWorkPermit::query()->with(['room', 'issuer', 'signer'])->latest('starts_at')->limit(60)->get();
        $current = $permits->filter(fn (HotWorkPermit $permit) => in_array($permit->status(), ['scheduled', 'active', 'fire watch', 'sign off'], true))
            ->sortBy(fn (HotWorkPermit $permit) => [array_search($permit->status(), ['sign off', 'active', 'fire watch', 'scheduled'], true), $permit->starts_at->timestamp])->values();

        return view('livewire.admin.hot-work-permits', [
            'rooms' => Area::query()->inUse()->orderBy('name')->get(['id', 'name', 'room_code']),
            'current' => $current,
            'past' => $permits->reject(fn (HotWorkPermit $permit) => $current->contains('id', $permit->id))->take(20)->values(),
        ]);
    }
}
