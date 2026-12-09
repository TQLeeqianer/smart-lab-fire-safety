<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\InsurancePolicy;
use App\Models\LossClaim;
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

    public function send(LossClaim $claim, User $by): void
    {
        $claim->update(['status' => 'Sent', 'submitted_at' => now(), 'insurance_policy_id' => $claim->insurance_policy_id ?? InsurancePolicy::current()?->id]);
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
        $claim->load(['items.checker', 'room.building', 'alert.triggerReading', 'alert.sensorNode', 'alert.resolver', 'policy', 'creator']);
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
        ];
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
