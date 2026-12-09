<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\InsurancePolicy;
use App\Models\LossClaim;
use App\Models\LossClaimItem;
use App\Services\LossClaimService;
use App\Services\RollCallService;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Loss & claims: after a fire, check each item in the room, then download the purchase list and the claim. */
class LossClaims extends Component
{
    use WithFileUploads;

    public ?int $claimId = null;

    public ?int $alertId = null;

    public ?int $roomId = null;

    /** @var array<int, string> */
    public array $repairCosts = [];

    /** @var array<int, string> */
    public array $notes = [];

    /** @var array<int, mixed> */
    public array $photos = [];

    public string $paidAmount = '';

    public string $insurer = '';

    public string $policyNumber = '';

    public string $sumInsured = '';

    public string $excess = '';

    public ?string $startsOn = null;

    public ?string $endsOn = null;

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('claim.manage'), 403);
        if ($policy = InsurancePolicy::current()) {
            $this->insurer = $policy->insurer;
            $this->policyNumber = $policy->policy_number;
            $this->sumInsured = (string) $policy->sum_insured;
            $this->excess = (string) $policy->excess;
            $this->startsOn = $policy->starts_on?->toDateString();
            $this->endsOn = $policy->ends_on?->toDateString();
        }
        $this->claimId = (int) request()->query('claim') ?: LossClaim::query()->latest('id')->value('id');
        $this->loadClaim();
    }

    public function savePolicy(): void
    {
        $data = $this->validate([
            'insurer' => ['required', 'string', 'max:160'],
            'policyNumber' => ['required', 'string', 'max:80'],
            'sumInsured' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'excess' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'startsOn' => ['nullable', 'date'],
            'endsOn' => ['nullable', 'date', 'after_or_equal:startsOn'],
        ], [], ['policyNumber' => 'policy number', 'sumInsured' => 'sum insured', 'endsOn' => 'end date', 'startsOn' => 'start date']);
        $values = ['insurer' => $data['insurer'], 'policy_number' => $data['policyNumber'], 'sum_insured' => $data['sumInsured'], 'excess' => $data['excess'], 'starts_on' => $data['startsOn'] ?: null, 'ends_on' => $data['endsOn'] ?: null];
        ($policy = InsurancePolicy::current()) ? $policy->update($values) : InsurancePolicy::query()->create($values);
        // Claims not sent yet follow the policy.
        LossClaim::query()->where('status', 'Checking')->update(['insurance_policy_id' => InsurancePolicy::current()->id]);
        $this->successMessage = 'Policy saved.';
    }

    public function start(LossClaimService $claims): void
    {
        $this->validate(['alertId' => ['nullable', 'exists:alert_events,id'], 'roomId' => ['nullable', 'exists:areas,id']]);
        if (! $this->alertId && ! $this->roomId) {
            $this->addError('alertId', 'Choose the fire, or a room.');

            return;
        }
        $claim = $this->alertId
            ? $claims->startForAlert(AlertEvent::query()->findOrFail($this->alertId), auth()->user())
            : $claims->startForRoom(Area::query()->findOrFail($this->roomId), auth()->user());
        $this->reset('alertId', 'roomId');
        $this->open($claim->id);
        $this->successMessage = 'Claim started. Check each item below.';
    }

    public function open(int $id): void
    {
        $this->claimId = $id;
        $this->successMessage = null;
        $this->loadClaim();
    }

    public function mark(int $itemId, string $condition, LossClaimService $claims): void
    {
        $item = $this->item($itemId);
        if ($condition === 'repairable') {
            $this->validate(["repairCosts.$itemId" => ['nullable', 'numeric', 'min:0', 'max:999999999']], [], ["repairCosts.$itemId" => 'repair cost']);
        }
        $cost = $this->repairCosts[$itemId] ?? '';
        $claims->check($item, $condition, $cost === '' ? null : (float) $cost, $this->notes[$itemId] ?? null, null, auth()->user());
    }

    public function saveDetails(int $itemId, LossClaimService $claims): void
    {
        $item = $this->item($itemId);
        $this->validate([
            "repairCosts.$itemId" => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            "notes.$itemId" => ['nullable', 'string', 'max:255'],
            "photos.$itemId" => ['nullable', 'image', 'max:8192'],
        ], [], ["repairCosts.$itemId" => 'repair cost', "photos.$itemId" => 'photo']);
        $cost = $this->repairCosts[$itemId] ?? '';
        $claims->check($item, $item->condition, $cost === '' ? null : (float) $cost, $this->notes[$itemId] ?? '', $this->photos[$itemId] ?? null, auth()->user());
        unset($this->photos[$itemId]);
        $this->successMessage = 'Saved '.$item->name.'.';
    }

    public function markRest(string $condition, LossClaimService $claims): void
    {
        $count = $claims->markUnchecked($this->claim(), $condition, auth()->user());
        $this->successMessage = $count.' '.str('item')->plural($count).' marked '.strtolower(LossClaimItem::CONDITIONS[$condition]).'.';
    }

    public function send(LossClaimService $claims): void
    {
        $claim = $this->claim();
        if ($claim->items()->where('condition', 'unchecked')->exists()) {
            $this->addError('send', 'Check every item first.');

            return;
        }
        $claims->send($claim, auth()->user());
        $this->successMessage = 'Marked as sent to the insurer.';
    }

    public function paid(LossClaimService $claims): void
    {
        $this->validate(['paidAmount' => ['required', 'numeric', 'min:0']], [], ['paidAmount' => 'amount paid']);
        $claims->paid($this->claim(), (float) $this->paidAmount, auth()->user());
        $this->successMessage = 'Marked as paid.';
    }

    public function render(): View
    {
        $claim = $this->claimId ? LossClaim::query()->with(['items', 'room.building', 'alert', 'policy'])->find($this->claimId) : null;

        return view('livewire.admin.loss-claims', [
            'claim' => $claim,
            'totals' => $claim?->totals(),
            'claims' => LossClaim::query()->with(['room', 'alert'])->latest('id')->limit(30)->get(),
            'fires' => AlertEvent::query()->with('sensorNode.area')->whereIn('alert_type', RollCallService::EVACUATION_TYPES)
                ->whereDoesntHave('lossClaim')->latest('triggered_at')->limit(30)->get(),
            'rooms' => Area::query()->orderBy('name')->get(['id', 'name', 'room_code']),
            'policy' => InsurancePolicy::current(),
            'conditions' => LossClaimItem::CONDITIONS,
        ]);
    }

    private function loadClaim(): void
    {
        $claim = $this->claimId ? LossClaim::query()->with('items')->find($this->claimId) : null;
        $this->repairCosts = $claim ? $claim->items->mapWithKeys(fn (LossClaimItem $item) => [$item->id => $item->repair_cost === null ? '' : (string) $item->repair_cost])->all() : [];
        $this->notes = $claim ? $claim->items->mapWithKeys(fn (LossClaimItem $item) => [$item->id => (string) $item->note])->all() : [];
        $this->paidAmount = $claim?->settled_amount !== null ? (string) $claim->settled_amount : '';
    }

    private function claim(): LossClaim
    {
        return LossClaim::query()->findOrFail($this->claimId);
    }

    private function item(int $id): LossClaimItem
    {
        return LossClaimItem::query()->where('loss_claim_id', $this->claimId)->findOrFail($id);
    }
}
