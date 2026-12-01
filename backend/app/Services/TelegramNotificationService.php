<?php

namespace App\Services;

use App\Jobs\DeliverTelegramNotification;
use App\Models\AlertEvent;
use App\Models\DutyRoster;
use App\Models\NotificationLog;
use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class TelegramNotificationService
{
    public function send(AlertEvent $alert, bool $escalation = false): NotificationLog
    {
        $alert->loadMissing('sensorNode.area');
        $onDutyUserIds = $this->onDutyUserIds($alert->sensorNode?->area?->building_id);
        $recipients = NotificationRecipient::query()
            ->where('is_active', true)
            ->get()
            ->filter(fn (NotificationRecipient $recipient): bool => $this->receives($recipient, $escalation, $onDutyUserIds))
            ->filter(fn (NotificationRecipient $recipient): bool => $this->meetsSeverity($alert->severity_level, $recipient->minimum_severity))
            ->unique('telegram_chat_id')
            ->values();
        if ($recipients->isEmpty() && $this->defaultChatId()) {
            $recipients->push(new NotificationRecipient(['display_name' => 'Default Telegram group', 'telegram_chat_id' => $this->defaultChatId()]));
        }
        $logs = $recipients->map(function (NotificationRecipient $recipient) use ($alert): NotificationLog {
            $log = $alert->notifications()->create([
                'user_id' => $recipient->user_id,
                'telegram_chat_id' => $recipient->telegram_chat_id,
                'message_status' => $this->credentialsAreConfigured() ? 'pending' : 'failed',
                'last_error' => $this->credentialsAreConfigured() ? null : 'Telegram credentials are not configured.',
            ]);
            if ($log->message_status === 'pending') {
                DeliverTelegramNotification::dispatch($log->id);
            }

            return $log;
        });

        return $logs->first() ?? $alert->notifications()->create(['message_status' => 'failed', 'last_error' => 'No Telegram recipient is configured.']);
    }

    public function retry(NotificationLog $log): NotificationLog
    {
        $queuedLog = DB::transaction(function () use ($log): ?NotificationLog {
            $lockedLog = NotificationLog::query()->lockForUpdate()->findOrFail($log->id);
            if ($lockedLog->message_status !== 'failed') {
                return null;
            }
            if (! $this->credentialsAreConfigured()) {
                $lockedLog->update([
                    'last_error' => 'Telegram credentials are not configured.',
                ]);

                return $lockedLog;
            }
            $lockedLog->update([
                'message_status' => 'pending',
                'last_error' => null,
                'sent_at' => null,
            ]);

            return $lockedLog;
        });
        if (! $queuedLog || $queuedLog->message_status !== 'pending') {
            return $log->fresh();
        }

        DeliverTelegramNotification::dispatch($queuedLog->id);

        return $queuedLog;
    }

    public function deliver(NotificationLog $log): NotificationLog
    {
        $alert = $log->alert()->with(['sensorNode', 'triggerReading', 'assetSnapshots'])->firstOrFail();
        $reading = $alert->triggerReading;
        $chatId = $log->telegram_chat_id;
        $token = $this->botToken();
        if (! $this->credentialsAreConfigured()) {
            $log->update([
                'message_status' => 'failed',
                'last_error' => 'Telegram credentials are not configured.',
            ]);

            return $log->fresh();
        }
        $log->increment('attempt_count');

        try {
            // The buttons let staff respond to and close the alert from Telegram (see TelegramAlertButtons).
            $response = Http::timeout(5)->retry(2, 200)->post("https://api.telegram.org/bot{$token}/sendMessage", array_filter([
                'chat_id' => $chatId,
                'text' => $this->messageFor($alert, $reading),
                'reply_markup' => TelegramAlertButtons::keyboardFor($alert),
            ], fn ($value) => $value !== null));
            $log->update([
                'message_status' => $response->successful() ? 'sent' : 'failed',
                'sent_at' => $response->successful() ? now() : null,
                'last_error' => $response->successful() ? null : 'Telegram returned HTTP '.$response->status().'.',
            ]);
        } catch (\Throwable $exception) {
            $log->update(['message_status' => 'failed', 'last_error' => str($exception->getMessage())->limit(1000)]);
        }

        return $log->fresh();
    }

    private function messageFor(AlertEvent $alert, mixed $reading): string
    {
        $node = $alert->sensorNode;
        if ($alert->alert_type === 'Sensor Offline') {
            return implode("\n", [
                "\u{1F534} SENSOR OFFLINE - {$alert->severity_level}",
                '',
                "Alert ID: #{$alert->id}",
                'Location: '.($node?->location ?? 'Unknown location'),
                'Sensor Node: '.($node?->node_code ?? 'Unknown node'),
                'No authenticated heartbeat has been received for at least 60 seconds.',
                '',
                'Required Action',
                '1. Check power and Wi-Fi connectivity.',
                '2. Inspect the sensor node hardware.',
                '3. Confirm that readings resume in SafeLab Monitor.',
            ]);
        }
        $temperature = $reading ? "{$reading->temperature} C" : 'Not available';
        $smokeLevel = $reading ? (string) $reading->smoke_level : 'Not available';
        $flameDetected = $reading ? ($reading->flame_detected ? 'Yes' : 'No') : 'Not available';
        $triggeredAt = $alert->triggered_at?->local()->format('d M Y, H:i') ?? 'Not available';

        return implode("\n", [
            "{$this->severityMarker($alert->severity_level)} FIRE SAFETY ALERT - {$alert->severity_level}",
            '',
            "Alert ID: #{$alert->id}",
            "Type: {$alert->alert_type}",
            'Location: '.($node?->location ?? 'Unknown location'),
            'Sensor Node: '.($node?->node_code ?? 'Unknown node'),
            "Triggered At: {$triggeredAt}",
            $this->peopleLine($alert),
            ...$this->assetLines($alert),
            ...array_filter([app(AlertConfidence::class)->line($alert)]),
            '',
            'Trigger Reading',
            "Temperature: {$temperature}",
            "Smoke Level: {$smokeLevel}",
            "Flame Detected: {$flameDetected}",
            '',
            'Required Action',
            '1. Inspect the affected area immediately.',
            '2. Review the incident in SafeLab Monitor.',
            '3. Press I\'m responding below, then Close with a note once the room has been checked.',
            '',
            "\u{1F4AC} Reply to this message to ask about this alert, e.g. \"what should I do?\" or \"is it getting worse?\"",
        ]);
    }

    /**
     * The equipment in the room when the alert started (the snapshot saved with the alert), most valuable first, so the
     * person who answers knows what is at stake before opening the app.
     *
     * @return list<string>
     */
    private function assetLines(AlertEvent $alert): array
    {
        $assets = $alert->assetSnapshots->sortByDesc(fn ($asset) => (float) $asset->estimated_value)->values();
        if ($assets->isEmpty()) {
            return ['Assets At Risk: none recorded for this room'];
        }
        $shown = $assets->take(5)->map(fn ($asset) => '- '.$asset->asset_name.($asset->estimated_value !== null ? ' (RM '.number_format((float) $asset->estimated_value, 2).')' : ''));
        $more = $assets->count() > 5 ? ['- and '.($assets->count() - 5).' more'] : [];

        return ['Assets At Risk: '.$assets->count().', total RM '.number_format((float) $assets->sum('estimated_value'), 2), ...$shown, ...$more];
    }

    /** Who signed in at the lab door and has not signed out, so whoever answers knows if someone may be inside. */
    private function peopleLine(AlertEvent $alert): string
    {
        $inside = app(RoomSignInService::class)->atAlert($alert)->whereNull('left');
        if ($inside->isEmpty()) {
            return 'Signed In To The Room: nobody (check anyway: not everyone signs in)';
        }

        return 'Signed In To The Room: '.$inside->count().' ('.$inside->pluck('name')->join(', ').')';
    }

    private function severityMarker(string $severity): string
    {
        return match (strtolower($severity)) {
            'high', 'critical' => "\u{1F534}",
            'medium' => "\u{1F7E1}",
            'low', 'normal' => "\u{1F535}",
            default => "\u{1F7E2}",
        };
    }

    private function credentialsAreConfigured(): bool
    {
        return (bool) $this->defaultChatId() && (bool) $this->botToken();
    }

    private function botToken(): ?string
    {
        return TelegramBotSetting::query()->active()->latest('id')->first()?->bot_token
            ?: config('services.telegram.bot_token');
    }

    private function defaultChatId(): ?string
    {
        return TelegramBotSetting::query()->active()->latest('id')->first()?->default_chat_id
            ?: config('services.telegram.chat_id');
    }

    /**
     * Fixed recipients (no linked staff member) always get alerts; a recipient linked to a
     * staff member gets them only while that person is on duty. Escalation-only recipients
     * get escalations and nothing else.
     *
     * @param  list<int>  $onDutyUserIds
     */
    private function receives(NotificationRecipient $recipient, bool $escalation, array $onDutyUserIds): bool
    {
        $onDuty = $recipient->user_id !== null && in_array((int) $recipient->user_id, $onDutyUserIds, true);
        if ($escalation) {
            return $recipient->receive_escalations_only || $onDuty;
        }

        return ! $recipient->receive_escalations_only && ($recipient->user_id === null || $onDuty);
    }

    /**
     * Staff on duty now for the alert's building, or for every building.
     *
     * @return list<int>
     */
    private function onDutyUserIds(?int $buildingId): array
    {
        return DutyRoster::query()->onDutyAt()->covering($buildingId)->get(['user_id', 'substitute_user_id'])
            ->map(fn (DutyRoster $roster): int => (int) ($roster->substitute_user_id ?? $roster->user_id))
            ->unique()
            ->values()
            ->all();
    }

    private function meetsSeverity(string $actual, string $minimum): bool
    {
        $levels = ['Low' => 1, 'Warning' => 2, 'High' => 3, 'Critical' => 4];

        return ($levels[$actual] ?? 0) >= ($levels[$minimum] ?? 0);
    }
}
