<?php

namespace App\Livewire\Admin;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\InsurancePolicy;
use App\Models\LossClaim;
use App\Models\LossClaimDocument;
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

    /** @var array<string, mixed> The claim form: cause, reports, when the insurer was told. */
    public array $details = [];

    public string $docKind = 'police_report';

    public mixed $docFile = null;

    public string $insurer = '';

    public string $insuredName = '';

    public string $propertyValue = '';

    public string $policyNumber = '';

    public string $sumInsured = '';

    public string $excess = '';

    public ?string $startsOn = null;

    public ?string $endsOn = null;

    public ?string $successMessage = null;

    private const DETAIL_FIELDS = ['cause', 'what_happened', 'premises_occupied', 'police_station', 'police_report_no', 'bomba_station', 'bomba_report_no', 'insurer_notified_on', 'insurer_claim_no', 'other_insurance'];

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('claim.manage'), 403);
        if ($policy = InsurancePolicy::current()) {
            $this->insurer = $policy->insurer;
            $this->policyNumber = $policy->policy_number;
            $this->insuredName = (string) $policy->insured_name;
            $this->propertyValue = $policy->property_value === null ? '' : (string) $policy->property_value;
            $this->sumInsured = (string) $policy->sum_insured;
            $this->excess = (string) $policy->excess;
            $this->startsOn = $policy->starts_on?->toDateString();
            $this->endsOn = $policy->ends_on?->toDateString();
        }
        $this->claimId = (int) request()->query('claim') ?: LossClaim::query()->latest('id')->value('id');
        // Opened from a fire alert: show its claim, or have that fire ready to start.
        if ($alert = AlertEvent::query()->whereIn('alert_type', RollCallService::EVACUATION_TYPES)->find((int) request()->query('alert'))) {
            $this->claimId = LossClaim::query()->where('alert_event_id', $alert->id)->value('id');
            $this->alertId = $this->claimId ? null : $alert->id;
        }
        $this->loadClaim();
    }

    public function savePolicy(): void
    {
        $data = $this->validate([
            'insurer' => ['required', 'string', 'max:160'],
            'policyNumber' => ['required', 'string', 'max:80'],
            'insuredName' => ['nullable', 'string', 'max:160'],
            'propertyValue' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'sumInsured' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'excess' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'startsOn' => ['nullable', 'date'],
            'endsOn' => ['nullable', 'date', 'after_or_equal:startsOn'],
        ], [], ['policyNumber' => 'policy number', 'insuredName' => 'insured name', 'propertyValue' => 'value of everything insured', 'sumInsured' => 'sum insured', 'endsOn' => 'end date', 'startsOn' => 'start date']);
        $values = ['insurer' => $data['insurer'], 'policy_number' => $data['policyNumber'], 'insured_name' => $data['insuredName'] ?: null, 'property_value' => $data['propertyValue'] === '' || $data['propertyValue'] === null ? null : $data['propertyValue'], 'sum_insured' => $data['sumInsured'], 'excess' => $data['excess'], 'starts_on' => $data['startsOn'] ?: null, 'ends_on' => $data['endsOn'] ?: null];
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
        $this->successMessage = null;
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

    public function saveClaimDetails(LossClaimService $claims): void
    {
        $data = $this->validate([
            'details.cause' => ['nullable', 'string', 'max:160'],
            'details.what_happened' => ['nullable', 'string', 'max:2000'],
            'details.premises_occupied' => ['nullable', 'in:0,1'],
            'details.police_station' => ['nullable', 'string', 'max:120'],
            'details.police_report_no' => ['nullable', 'string', 'max:60'],
            'details.bomba_station' => ['nullable', 'string', 'max:120'],
            'details.bomba_report_no' => ['nullable', 'string', 'max:60'],
            'details.insurer_notified_on' => ['nullable', 'date', 'before_or_equal:today'],
            'details.insurer_claim_no' => ['nullable', 'string', 'max:60'],
            'details.other_insurance' => ['nullable', 'string', 'max:255'],
        ], [], ['details.insurer_notified_on' => 'date the insurer was told', 'details.what_happened' => 'what happened'])['details'] ?? [];
        $values = collect(self::DETAIL_FIELDS)->mapWithKeys(fn ($field) => [$field => ($data[$field] ?? '') === '' ? null : $data[$field]])->all();
        $claims->saveDetails($this->claim(), $values, auth()->user());
        $this->successMessage = 'Claim details saved.';
    }

    public function uploadDocument(LossClaimService $claims): void
    {
        $this->validate([
            'docKind' => ['required', 'in:'.implode(',', array_keys(LossClaimDocument::KINDS))],
            'docFile' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,heic', 'max:10240'],
        ], [], ['docFile' => 'file', 'docKind' => 'kind of paper']);
        $document = $claims->addDocument($this->claim(), $this->docKind, $this->docFile, auth()->user());
        $this->reset('docFile');
        $this->successMessage = 'Added: '.LossClaimDocument::KINDS[$document->kind].'.';
    }

    public function removeDocument(int $id, LossClaimService $claims): void
    {
        $claims->removeDocument(LossClaimDocument::query()->where('loss_claim_id', $this->claimId)->findOrFail($id));
        $this->successMessage = 'Removed.';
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
        $claim = $this->claimId ? LossClaim::query()->with(['items', 'room.building', 'alert', 'policy', 'documents'])->find($this->claimId) : null;

        return view('livewire.admin.loss-claims', [
            'claim' => $claim,
            'readiness' => $claim ? app(LossClaimService::class)->readiness($claim) : [],
            'kinds' => LossClaimDocument::KINDS,
            'totals' => $claim?->totals(),
            'claims' => LossClaim::query()->with(['room', 'alert'])->latest('id')->limit(30)->get(),
            'fires' => AlertEvent::query()->with('sensorNode.area')->whereIn('alert_type', RollCallService::EVACUATION_TYPES)
                ->whereDoesntHave('lossClaim')->latest('triggered_at')->limit(30)->get(),
            'rooms' => Area::query()->inUse()->orderBy('name')->get(['id', 'name', 'room_code']),
            'policy' => InsurancePolicy::current(),
            'conditions' => LossClaimItem::CONDITIONS,
        ]);
    }

    private function loadClaim(): void
    {
        $claim = $this->claimId ? LossClaim::query()->with('items')->find($this->claimId) : null;
        $this->repairCosts = $claim ? $claim->items->mapWithKeys(fn (LossClaimItem $item) => [$item->id => $item->repair_cost === null ? '' : (string) $item->repair_cost])->all() : [];
        $this->notes = $claim ? $claim->items->mapWithKeys(fn (LossClaimItem $item) => [$item->id => (string) $item->note])->all() : [];
        $this->details = $claim ? collect(self::DETAIL_FIELDS)->mapWithKeys(fn ($field) => [$field => match (true) {
            $field === 'insurer_notified_on' => $claim->insurer_notified_on?->toDateString() ?? '',
            $field === 'premises_occupied' => $claim->premises_occupied === null ? '' : (string) (int) $claim->premises_occupied,
            default => (string) $claim->{$field},
        }])->all() : [];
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
