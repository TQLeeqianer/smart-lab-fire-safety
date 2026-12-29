<?php

namespace App\Livewire\Admin;

use App\Models\Building;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\RollCall;
use App\Models\User;
use App\Services\EmergencyResponseService;
use App\Services\RollCallService;
use Illuminate\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/** Each building's assembly point with its QR poster, and the live headcount while a roll call runs. */
class RollCallBoard extends Component
{
    /** @var array<int, string> building id => assembly point name being typed */
    public array $pointNames = [];

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.view'), 403);
        $this->pointNames = MusterPoint::query()->pluck('name', 'building_id')->all();
    }

    public function savePoint(int $buildingId, RollCallService $rollCalls): void
    {
        abort_unless(auth()->user()?->hasPermission('settings.manage'), 403);
        $this->validate(["pointNames.$buildingId" => ['required', 'string', 'max:120']], ["pointNames.$buildingId.required" => 'Name the assembly point, for example Car park A.']);
        $point = $rollCalls->setUp(Building::query()->findOrFail($buildingId), trim($this->pointNames[$buildingId]));
        $this->successMessage = 'Assembly point saved. Print the QR poster and put it up at '.$point->name.'.';
    }

    public function start(int $pointId, RollCallService $rollCalls): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $rollCalls->start(MusterPoint::query()->findOrFail($pointId), auth()->user());
        $this->successMessage = null;
    }

    /** The main assembly point is blocked or unsafe: everyone goes to the backup. $back undoes it. */
    public function moveToBackup(int $rollCallId, RollCallService $rollCalls, bool $back = false): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $call = RollCall::query()->with('musterPoint')->findOrFail($rollCallId);
        $rollCalls->moveToBackup($call, auth()->user(), $back);
        $this->successMessage = $back ? 'Everyone is told to go to '.$call->musterPoint->name.' again.' : 'Everyone is told to go to '.$call->musterPoint->backup_name.'.';
    }

    public function end(int $rollCallId, RollCallService $rollCalls): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $rollCalls->end(RollCall::query()->findOrFail($rollCallId), auth()->user());
        $this->successMessage = 'Roll call ended.';
    }

    /** A lecturer saw this person at the assembly point. Pressing again takes the tick back. */
    public function tick(int $rollCallId, int $userId, EmergencyResponseService $emergency): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $call = RollCall::query()->whereNull('ended_at')->findOrFail($rollCallId);
        $person = User::query()->findOrFail($userId);
        $emergency->checkInFor($call, $person)?->confirmed_at
            ? $emergency->unconfirm($call, $person, auth()->user())
            : $emergency->confirm($call, $person, auth()->user());
    }

    /** "Whole class here". */
    public function tickClass(int $rollCallId, int $classId, EmergencyResponseService $emergency): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $class = LabClass::query()->with('students')->findOrFail($classId);
        $count = $emergency->confirmClass(RollCall::query()->whereNull('ended_at')->findOrFail($rollCallId), $class, auth()->user());
        $this->successMessage = $class->name.': '.$count.' ticked.';
    }

    /** A new alert may have started a roll call. */
    #[On('alerts-updated')]
    public function refresh(): void {}

    public function render(RollCallService $rollCalls): View
    {
        // A roll call that is running always shows, even in a removed building.
        $buildings = Building::query()->where(fn ($query) => $query->inUse()->orWhereHas('musterPoint.activeRollCall'))->with(['musterPoint.activeRollCall.alert', 'musterPoint.rollCalls' => fn ($query) => $query->whereNotNull('ended_at')->latest('started_at')->limit(3)->withCount([
            'checkIns as safe_count' => fn ($query) => $query->where('needs_help', false),
            'checkIns as help_count' => fn ($query) => $query->where('needs_help', true),
        ])])->orderBy('name')->get();

        $boards = $buildings->map(fn (Building $building) => $building->musterPoint?->activeRollCall)->filter()
            ->mapWithKeys(fn (RollCall $call) => [$call->id => $rollCalls->board($call)]);

        return view('livewire.admin.roll-call-board', [
            'buildings' => $buildings,
            'boards' => $boards,
            'labs' => $buildings->mapWithKeys(fn (Building $building) => [$building->id => $rollCalls->labs($building, $boards->get($building->musterPoint?->activeRollCall?->id))]),
            'running' => $buildings->contains(fn (Building $building) => $building->musterPoint?->activeRollCall !== null),
        ]);
    }
}
