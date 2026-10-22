<?php

namespace App\Livewire\Admin;

use App\Models\Asset;
use App\Models\FireEquipmentCheck;
use App\Services\FireSafetyCompliance;
use Illuminate\View\View;
use Livewire\Component;

/** Monthly fire equipment checks, service dates and a readiness score for a BOMBA inspection. */
class FireSafety extends Component
{
    public ?int $checkingId = null;

    /** @var array<string, bool> item key => fine */
    public array $answers = [];

    public string $serviceDueOn = '';

    public string $checkNotes = '';

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage'), 403);
    }

    public function startCheck(int $assetId): void
    {
        $asset = Asset::query()->with(['assetType', 'latestFireCheck'])->findOrFail($assetId);
        $this->checkingId = $asset->id;
        // Every item starts ticked: the person unticks what is wrong.
        $this->answers = array_fill_keys(array_keys(FireSafetyCompliance::itemsFor($asset)), true);
        $this->serviceDueOn = $asset->latestFireCheck?->service_due_on?->format('Y-m-d') ?? '';
        $this->checkNotes = '';
        $this->successMessage = null;
        $this->resetValidation();
    }

    public function cancelCheck(): void
    {
        $this->reset('checkingId', 'answers', 'serviceDueOn', 'checkNotes');
    }

    public function saveCheck(FireSafetyCompliance $compliance): void
    {
        abort_unless(auth()->user()?->hasPermission('asset.manage'), 403);
        $asset = Asset::query()->with('assetType')->findOrFail($this->checkingId);
        $this->validate([
            'answers' => ['array'],
            'answers.*' => ['boolean'],
            'serviceDueOn' => [FireSafetyCompliance::isExtinguisher($asset) ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'checkNotes' => ['nullable', 'string', 'max:1000'],
        ], ['serviceDueOn.required' => 'Enter the next service date printed on the extinguisher tag.']);

        $check = $compliance->record($asset, $this->answers, $this->serviceDueOn ?: null, trim($this->checkNotes), auth()->user());
        $this->successMessage = $check->passed
            ? $asset->asset_name.' checked: everything is fine.'
            : $asset->asset_name.' checked: '.count($check->failed_items).' problem'.(count($check->failed_items) === 1 ? '' : 's').' recorded. Get it fixed or replaced.';
        $this->cancelCheck();
    }

    public function render(FireSafetyCompliance $compliance): View
    {
        $equipment = $compliance->equipment();
        $checking = $this->checkingId ? $equipment->first(fn (array $item) => $item['asset']->id === $this->checkingId) : null;

        return view('livewire.admin.fire-safety', [
            'equipment' => $equipment,
            'summary' => $compliance->summary($equipment),
            'checking' => $checking,
            'checkItems' => $checking ? FireSafetyCompliance::itemsFor($checking['asset']) : [],
            'recent' => FireEquipmentCheck::query()->with(['asset.area', 'checker'])->latest('checked_at')->latest('id')->take(8)->get(),
        ]);
    }
}
