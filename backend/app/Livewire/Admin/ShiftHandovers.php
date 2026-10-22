<?php

namespace App\Livewire\Admin;

use App\Models\ShiftHandover;
use App\Services\ShiftHandoverService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The handover sheet each shift leaves for the next one, made automatically when a rostered shift ends. */
class ShiftHandovers extends Component
{
    #[Url(as: 'handover')]
    public ?int $selectedId = null;

    public string $notes = '';

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.view'), 403);
        $this->selectedId ??= ShiftHandover::query()->latest('ends_at')->value('id');
        $this->notes = (string) ShiftHandover::query()->whereKey($this->selectedId)->value('notes');
    }

    public function select(int $id): void
    {
        $this->selectedId = ShiftHandover::query()->findOrFail($id)->id;
        $this->notes = (string) ShiftHandover::query()->whereKey($id)->value('notes');
        $this->successMessage = null;
        $this->resetValidation();
    }

    /** A handover for the shift running now, covering it so far. It is made again with everything when the shift ends. */
    public function makeNow(ShiftHandoverService $handovers): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $shift = $handovers->currentShift();
        if (! $shift) {
            $this->addError('makeNow', 'Nobody is rostered right now, so there is no shift to hand over.');

            return;
        }
        $this->select($handovers->generate($shift[0], $shift[1], auth()->user())->id);
        $this->successMessage = 'Handover made for the shift so far. It is made again with everything when the shift ends; your notes are kept.';
    }

    public function saveNotes(ShiftHandoverService $handovers): void
    {
        abort_unless(auth()->user()?->hasPermission('alert.acknowledge'), 403);
        $this->validate(['notes' => ['nullable', 'string', 'max:2000']]);
        $handovers->addNotes(ShiftHandover::query()->findOrFail($this->selectedId), $this->notes, auth()->user());
        $this->successMessage = 'Notes saved for the next shift.';
    }

    public function render(): View
    {
        return view('livewire.admin.shift-handovers', [
            'handovers' => ShiftHandover::query()->latest('ends_at')->limit(30)->get(['id', 'starts_at', 'ends_at', 'complete', 'summary', 'notes']),
            'handover' => $this->selectedId ? ShiftHandover::query()->with('notesAuthor')->find($this->selectedId) : null,
        ]);
    }
}
