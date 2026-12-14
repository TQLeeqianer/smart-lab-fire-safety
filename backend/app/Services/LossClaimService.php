<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\InsurancePolicy;
use App\Models\LossClaim;
use App\Models\LossClaimDocument;
use App\Models\LossClaimItem;
use App\Models\User;
use App\Support\XlsxWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * After a fire: list everything that was in the room, let someone mark each item, then give the purchase list to
 * buy it all again and the claim to send to the insurer. Values are copied when the claim starts.
 */
class LossClaimService
{
    public const PHOTO_DISK = 'local';

    public function __construct(private readonly ActivityLogger $activity) {}

    /** The claim for this fire, started with every item that was in the room. Pressing again opens the same one. */
    public function startForAlert(AlertEvent $alert, User $by): LossClaim
    {
        $existing = LossClaim::query()->where('alert_event_id', $alert->id)->first();
        if ($existing) {
            return $existing;
        }
        $room = $alert->sensorNode?->area;
        $claim = $this->create($room, $by, ['alert_event_id' => $alert->id, 'incident_at' => $alert->triggered_at]);
        // Items recorded with the alert but deleted since still count: they were in the room.
        $alert->assetSnapshots()->whereNotIn('asset_id', $claim->items()->pluck('asset_id')->filter())->get()
            ->each(fn ($snapshot) => $claim->items()->create([
                'asset_id' => null, 'name' => $snapshot->asset_name, 'kind' => $snapshot->asset_type,
                'value' => (float) $snapshot->estimated_value,
            ]));

        return $claim;
    }

    public function startForRoom(Area $room, User $by): LossClaim
    {
        return $this->create($room, $by, ['incident_at' => now()]);
    }

    /** One item, marked after looking at it. A photo is kept for the insurer. */
    public function check(LossClaimItem $item, string $condition, ?float $repairCost, ?string $note, ?UploadedFile $photo, User $by): LossClaimItem
    {
        abort_unless(array_key_exists($condition, LossClaimItem::CONDITIONS), 422);
        abort_if($item->claim->status === 'Paid', 422, 'This claim is paid and closed.');
        $values = [
            'condition' => $condition,
            'repair_cost' => $condition === 'repairable' ? $repairCost : null,
            'note' => $note !== null ? (trim($note) ?: null) : $item->note,
            'checked_by' => $condition === 'unchecked' ? null : $by->id,
            'checked_at' => $condition === 'unchecked' ? null : now(),
        ];
        if ($photo) {
            if ($item->photo_path) {
                Storage::disk(self::PHOTO_DISK)->delete($item->photo_path);
            }
            $values['photo_path'] = $photo->store('claim-photos/'.$item->loss_claim_id, self::PHOTO_DISK);
        }
        $item->update($values);

        return $item;
    }

    /** "Mark the rest": every item not looked at yet gets the same condition, e.g. all destroyed after a total loss. */
    public function markUnchecked(LossClaim $claim, string $condition, User $by): int
    {
        abort_unless(in_array($condition, ['destroyed', 'fine'], true), 422);

        return $claim->items()->where('condition', 'unchecked')->update(['condition' => $condition, 'checked_by' => $by->id, 'checked_at' => now()]);
    }

    /** @param array<string, mixed> $values The claim form: cause, police and Bomba reports, when the insurer was told. */
    public function saveDetails(LossClaim $claim, array $values, User $by): void
    {
        abort_if($claim->status === 'Paid', 422, 'This claim is paid and closed.');
        $claim->update($values);
        $this->activity->record('claim.details', $claim, array_keys(array_filter($values, fn ($value) => $value !== null && $value !== '')), $by);
    }

    public function addDocument(LossClaim $claim, string $kind, UploadedFile $file, User $by): LossClaimDocument
    {
        abort_unless(array_key_exists($kind, LossClaimDocument::KINDS), 422);
        abort_if($claim->status === 'Paid', 422, 'This claim is paid and closed.');

        return $claim->documents()->create([
            'kind' => $kind,
            'path' => $file->store('claim-documents/'.$claim->id, self::PHOTO_DISK),
            'original_name' => mb_substr($file->getClientOriginalName() ?: $kind, 0, 255),
            'uploaded_by' => $by->id,
        ]);
    }

    public function removeDocument(LossClaimDocument $document): void
    {
        abort_if($document->claim->status === 'Paid', 422, 'This claim is paid and closed.');
        Storage::disk(self::PHOTO_DISK)->delete($document->path);
        $document->delete();
    }

    /**
     * What the insurer will ask for, and whether the claim has it yet. Based on Malaysian fire policy wording
     * (notice at once, written claim within 14 to 15 days) and the papers insurers list for a fire claim.
     *
     * @return list<array{key: string, label: string, done: bool, hint: string}>
     */
    public function readiness(LossClaim $claim): array
    {
        $claim->loadMissing(['items', 'documents', 'policy']);
        $has = fn (string $kind) => $claim->documents->contains('kind', $kind);
        $damaged = $claim->items->whereIn('condition', ['destroyed', 'repairable', 'used_up']);
        $repairable = $claim->items->where('condition', 'repairable');
        $due = $claim->claimDueOn();
        $policy = $claim->policy ?? InsurancePolicy::current();

        return [
            ['key' => 'policy', 'label' => 'Policy covers the day of the fire', 'done' => $policy !== null && $policy->covers($claim->incident_at),
                'hint' => $policy ? 'Check the policy dates.' : 'Add the insurance policy first.'],
            ['key' => 'items', 'label' => 'Every item checked', 'done' => $claim->items->isNotEmpty() && $claim->items->where('condition', 'unchecked')->isEmpty(),
                'hint' => 'Mark each item destroyed, can repair, used up or fine.'],
            ['key' => 'notified', 'label' => 'Insurer told in writing', 'done' => $claim->insurer_notified_on !== null,
                'hint' => 'Tell the insurer at once. The written claim is due by '.($due?->format('j M Y') ?? 'about 14 days after the fire').'.'],
            ['key' => 'cause', 'label' => 'How the fire happened', 'done' => filled($claim->cause) && filled($claim->what_happened),
                'hint' => 'The cause and a short account. The sensor log below backs up the time.'],
            ['key' => 'police', 'label' => 'Police report', 'done' => filled($claim->police_report_no) && $has('police_report'),
                'hint' => 'Make a report at the nearest police station, then upload a copy and write its number.'],
            ['key' => 'bomba', 'label' => 'Bomba fire report (SLKK)', 'done' => filled($claim->bomba_report_no) && $has('bomba_report'),
                'hint' => 'Apply at the fire station that came: a copy of the police report, IC, the policy and RM100.'],
            ['key' => 'photos', 'label' => 'Photo of each damaged item', 'done' => $damaged->isNotEmpty() && $damaged->every(fn (LossClaimItem $item) => filled($item->photo_path)),
                'hint' => 'Take them before anything is cleaned up or thrown away.'],
            ['key' => 'invoices', 'label' => 'Purchase invoices', 'done' => $has('invoice'),
                'hint' => 'Proof of what each lost item cost: invoices or the asset register.'],
            ['key' => 'quotes', 'label' => 'Repair quotations', 'done' => $repairable->isEmpty() || $has('quotation'),
                'hint' => 'A quotation for each item that can be repaired.'],
        ];
    }

    /** Everything in one file to send: the claim PDF, the purchase list, every photo and paper. */
    public function pack(LossClaim $claim, string $claimPdf): string
    {
        $path = tempnam(sys_get_temp_dir(), 'claim');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $ref = $claim->reference();
        $zip->addFromString($ref.' claim.pdf', $claimPdf);
        $zip->addFromString($ref.' purchase list.xlsx', $this->purchaseList($claim));
        $disk = Storage::disk(self::PHOTO_DISK);
        foreach ($claim->documentsInOrder() as $i => $document) {
            if ($disk->exists($document->path)) {
                $zip->addFromString('documents/'.($i + 1).' '.LossClaimDocument::KINDS[$document->kind].' - '.basename($document->original_name), $disk->get($document->path));
            }
        }
        foreach ($claim->items as $item) {
            if ($item->photo_path && $disk->exists($item->photo_path)) {
                $zip->addFromString('photos/'.str($item->name)->slug().'-'.$item->id.'.'.pathinfo($item->photo_path, PATHINFO_EXTENSION), $disk->get($item->photo_path));
            }
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    public function send(LossClaim $claim, User $by): void
    {
        $claim->update(['status' => 'Sent', 'submitted_at' => now(), 'insurer_notified_on' => $claim->insurer_notified_on ?? today(), 'insurance_policy_id' => $claim->insurance_policy_id ?? InsurancePolicy::current()?->id]);
        $this->activity->record('claim.sent', $claim, $claim->totals(), $by);
    }

    public function paid(LossClaim $claim, float $amount, User $by): void
    {
        $claim->update(['status' => 'Paid', 'settled_amount' => $amount]);
        $this->activity->record('claim.paid', $claim, ['amount' => $amount], $by);
    }

    /** The shopping list: everything destroyed or used up, as an Excel file. */
    public function purchaseList(LossClaim $claim): string
    {
        $items = $claim->items()->whereIn('condition', LossClaimItem::REBUY)->get();
        $rows = $items->map(fn (LossClaimItem $item) => [
            $item->name, $item->kind, $item->asset_code, $item->contents,
            LossClaimItem::CONDITIONS[$item->condition], $item->purchase_date?->format('Y-m-d'), $item->value, $item->note,
        ])->values()->all();
        $rows[] = ['Total', null, null, null, null, null, round((float) $items->sum('value'), 2), null];

        return XlsxWriter::make(
            'Purchase list',
            ['Item', 'Kind', 'Asset code', 'Contents', 'Condition', 'Bought on', 'Value to buy again', 'Note'],
            $rows,
            moneyColumns: [6],
            widths: [32, 22, 14, 34, 12, 12, 18, 30],
        );
    }

    /** @return array<string, mixed> What the claim PDF shows. */
    public function claimDocument(LossClaim $claim): array
    {
        $claim->load(['items.checker', 'room.building', 'alert.triggerReading', 'alert.sensorNode', 'alert.resolver', 'policy', 'creator', 'documents']);
        $photos = $claim->items->filter(fn (LossClaimItem $item) => $item->photo_path && Storage::disk(self::PHOTO_DISK)->exists($item->photo_path))
            ->mapWithKeys(function (LossClaimItem $item) {
                $bytes = Storage::disk(self::PHOTO_DISK)->get($item->photo_path);
                $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/jpeg';

                return [$item->id => 'data:'.$type.';base64,'.base64_encode($bytes)];
            })->all();

        return [
            'claim' => $claim,
            'totals' => $claim->totals(),
            'policy' => $claim->policy ?? InsurancePolicy::current(),
            'reading' => $claim->alert?->triggerReading,
            'photos' => $photos,
            'readiness' => $this->readiness($claim),
            'timeline' => $this->sensorTimeline($claim),
        ];
    }

    /**
     * The sensor's record around the fire: the readings from 10 minutes before the alarm to 30 minutes after,
     * thinned to at most 12 rows. An insurer can see when it started and how fast it grew.
     *
     * @return list<array{at: string, temperature: mixed, smoke: mixed, flame: bool}>
     */
    private function sensorTimeline(LossClaim $claim): array
    {
        $alert = $claim->alert;
        if (! $alert?->node_id || ! $alert->triggered_at) {
            return [];
        }
        $rows = \App\Models\SensorReading::query()->where('node_id', $alert->node_id)
            ->whereBetween('recorded_at', [$alert->triggered_at->copy()->subMinutes(10), $alert->triggered_at->copy()->addMinutes(30)])
            ->orderBy('recorded_at')->get(['recorded_at', 'temperature', 'smoke_level', 'flame_detected']);
        $step = max(1, (int) ceil($rows->count() / 12));

        return $rows->values()->filter(fn ($row, $i) => $i % $step === 0 || $i === $rows->count() - 1)
            ->map(fn ($row) => ['at' => $row->recorded_at->local()->format('d M Y H:i:s'), 'temperature' => $row->temperature, 'smoke' => $row->smoke_level, 'flame' => (bool) $row->flame_detected])
            ->values()->all();
    }

    /** @param array<string, mixed> $values */
    private function create(?Area $room, User $by, array $values): LossClaim
    {
        $claim = LossClaim::query()->create([
            'area_id' => $room?->id,
            'insurance_policy_id' => InsurancePolicy::current()?->id,
            'status' => 'Checking',
            'created_by' => $by->id,
            ...$values,
        ]);
        if ($room) {
            Asset::query()->with('assetType')->where('area_id', $room->id)->orderBy('asset_name')->get()
                ->each(fn (Asset $asset) => $claim->items()->create([
                    'asset_id' => $asset->id,
                    'name' => $asset->asset_name,
                    'kind' => $asset->assetType?->name ?? $asset->asset_type,
                    'asset_code' => $asset->asset_code,
                    'contents' => $asset->contents,
                    'purchase_date' => $asset->purchase_date,
                    'value' => (float) $asset->estimated_value,
                ]));
        }
        $this->activity->record('claim.started', $claim, ['room' => $room?->name, 'alert_id' => $claim->alert_event_id], $by);

        return $claim;
    }
}
