<?php

namespace App\Services;

use App\Models\AlertReceipt;

/**
 * Notes the first moment an open alert reached a person's screen (the web pages or the mobile app), so Reports can
 * show how long the system took to put an alert in front of people.
 */
class AlertDelivery
{
    public const WEB = 'web';

    public const APP = 'mobile';

    /** @param iterable<int|string> $alertIds */
    public static function shown(iterable $alertIds, ?int $userId, string $channel): void
    {
        $ids = collect($alertIds)->map(fn ($id): int => (int) $id)->unique()->values();
        if ($userId === null || $ids->isEmpty()) {
            return;
        }
        // Look first rather than insert-and-ignore: the screens ask every few seconds and only the first time counts.
        $known = AlertReceipt::query()->where('user_id', $userId)->where('channel', $channel)->whereIn('alert_id', $ids)->pluck('alert_id')->all();
        $now = now();
        $rows = $ids->diff($known)->map(fn (int $id): array => [
            'alert_id' => $id, 'user_id' => $userId, 'channel' => $channel,
            'delivered_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ])->values()->all();
        if ($rows !== []) {
            // Another tab may have written the same row a moment ago; that one is just as good.
            AlertReceipt::query()->insertOrIgnore($rows);
        }
    }
}
