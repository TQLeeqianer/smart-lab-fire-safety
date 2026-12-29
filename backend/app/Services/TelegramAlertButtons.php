<?php

namespace App\Services;

use App\Jobs\PrepareClosingRecord;
use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\Assistant\ClosingNoteWriter;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The buttons under each alert message. "I'm responding" records who is going, the same as the button in the app.
 * "Close" asks for a closing note first, shows it back with Resolved / False alarm / Cancel, and only closes the
 * alert when the same person presses one of those. When an AI model is set up, the note is shown as a short incident
 * record (cause, action taken, follow-up) written from the person's own words by ClosingNoteWriter, and "Use my words
 * only" drops it. The AI never presses these buttons and never closes anything: they are plain code.
 */
class TelegramAlertButtons
{
    public const NOTE_MINUTES = 10;

    public function __construct(
        private readonly AlertLifecycleService $lifecycle,
        private readonly ActivityLogger $activity,
        private readonly TelegramBotApi $telegram,
    ) {}

    /** @return array{inline_keyboard: list<list<array<string, string>>>}|null */
    public static function keyboardFor(AlertEvent $alert): ?array
    {
        $rows = match ($alert->alert_status) {
            'New' => [[self::button("\u{1F64B} I'm responding", "ack:{$alert->id}"), self::button("\u{2705} Close", "close:{$alert->id}")]],
            'Acknowledged' => [[self::button("\u{2705} Close", "close:{$alert->id}")]],
            default => null,
        };
        // Like BossBuddy's call button: ask SafeLab AI about this alert by voice. Telegram only opens public https links.
        if ($rows && BrigadeCaller::canLink()) {
            $rows[] = [['text' => "\u{1F4DE} Call SafeLab AI", 'url' => CallToken::staff($alert->id, null)->url()]];
        }

        return $rows ? ['inline_keyboard' => $rows] : null;
    }

    /** @param array<string, mixed> $callback Telegram callback_query */
    public function press(TelegramBotSetting $setting, array $callback): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $chatId = (string) data_get($callback, 'message.chat.id', '');
        $messageId = (int) data_get($callback, 'message.message_id', 0);
        $fromId = (string) data_get($callback, 'from.id', '');
        $data = (string) ($callback['data'] ?? '');
        if ($callbackId === '' || $chatId === '' || $fromId === '') {
            return;
        }
        $user = self::userFor($fromId);
        if (! $user) {
            $this->telegram->answerButton($setting, $callbackId, 'Your Telegram account is not linked to a SafeLab user, so it cannot respond to alerts. Ask an administrator to add you as a recipient.', true);

            return;
        }

        if (preg_match('/^ack:(\d+)$/', $data, $m)) {
            $this->respond($setting, $callbackId, $chatId, $messageId, $user, (int) $m[1]);
        } elseif (preg_match('/^close:(\d+)$/', $data, $m)) {
            $this->askForNote($setting, $callbackId, $chatId, $fromId, $user, (int) $m[1]);
        } elseif (preg_match('/^fin:([A-Za-z0-9]{12}):([rfxw])$/', $data, $m)) {
            $this->finish($setting, $callbackId, $chatId, $messageId, $fromId, $user, $m[1], $m[2]);
        } else {
            $this->telegram->answerButton($setting, $callbackId, 'This button is no longer used.');
        }
    }

    /** Whether this person pressed Close and still has to write the closing note. */
    public function awaitsNote(TelegramBotSetting $setting, string $chatId, string $fromId): bool
    {
        return Cache::has($this->noteKey($setting, $chatId, $fromId));
    }

    /** Takes the closing note when this person pressed Close and has not written it yet; null when no note is awaited. */
    public function takeNote(TelegramBotSetting $setting, string $chatId, string $fromId, string $text): ?string
    {
        $key = $this->noteKey($setting, $chatId, $fromId);
        $alertId = Cache::get($key);
        if (! $alertId) {
            return null;
        }
        if (strtolower($text) === '/cancel') {
            Cache::forget($key);

            return "Cancelled. Alert #{$alertId} is still open.";
        }
        if (str_starts_with($text, '/')) {
            return null;
        }
        $note = trim($text);
        if (mb_strlen($note) < 3) {
            return 'Please write a closing note of at least 3 characters: what you found and how it was handled. Send /cancel to stop.';
        }
        Cache::forget($key);
        // Writing the record may take a few seconds with the AI, so it runs outside the webhook request.
        PrepareClosingRecord::dispatch($setting->id, $chatId, $fromId, (int) $alertId, mb_substr($note, 0, 1000));

        return '';
    }

    /**
     * Shows the note (as a record when there is one) with the outcome buttons. Nothing is saved until the person who
     * wrote the note presses Resolved or False alarm.
     *
     * @param  array{cause: string, action_taken: string, follow_up: string, suggested_outcome: string}|null  $record
     */
    public function offerClose(TelegramBotSetting $setting, string $chatId, string $fromId, int $alertId, string $note, ?array $record): void
    {
        $token = Str::random(12);
        Cache::put($this->confirmKey($token), [
            'setting_id' => $setting->id, 'chat_id' => $chatId, 'from_id' => $fromId, 'alert_id' => $alertId, 'note' => $note, 'record' => $record,
        ], now()->addMinutes(self::NOTE_MINUTES));
        $buttons = [[
            self::button("\u{2705} Resolved", "fin:{$token}:r"),
            self::button("\u{26AA} False alarm", "fin:{$token}:f"),
            self::button("\u{2716} Cancel", "fin:{$token}:x"),
        ]];
        if (! $record) {
            $this->telegram->send($setting, $chatId, "Close alert #{$alertId} with this note?\n\n\u{201C}{$note}\u{201D}\n\nPick how it ended:", ['inline_keyboard' => $buttons]);

            return;
        }
        $buttons[] = [self::button("\u{270F}\u{FE0F} Use my words only", "fin:{$token}:w")];
        $lines = array_map(fn (string $key, string $label) => "{$label}: {$record[$key]}", array_keys(ClosingNoteWriter::FIELDS), ClosingNoteWriter::FIELDS);
        $suggestion = $record['suggested_outcome'] === 'Unclear' ? '' : "\nAI suggestion: {$record['suggested_outcome']}. You decide.";
        $this->telegram->send($setting, $chatId, implode("\n", [
            "Close alert #{$alertId} with this record?",
            '',
            ...$lines,
            "Your words: \u{201C}{$note}\u{201D}",
            '',
            "The record was written by AI from your words only; check it before you pick.{$suggestion}",
        ]), ['inline_keyboard' => $buttons]);
    }

    public static function userFor(string $telegramId): ?User
    {
        $user = NotificationRecipient::query()->where('telegram_chat_id', $telegramId)->where('is_active', true)
            ->whereNotNull('user_id')->with('user.role')->first()?->user;

        return $user && $user->user_status === 'Active' ? $user : null;
    }

    private function respond(TelegramBotSetting $setting, string $callbackId, string $chatId, int $messageId, User $user, int $alertId): void
    {
        $alert = AlertEvent::query()->with('acknowledgements.user')->find($alertId);
        if (! $user->hasPermission('alert.acknowledge')) {
            $this->deny($setting, $callbackId, $alert, $user, 'respond');

            return;
        }
        if (! $alert || $alert->alert_status !== 'New') {
            $this->telegram->answerButton($setting, $callbackId, $this->alreadyText($alert), true);
            if ($alert && $messageId) {
                $this->telegram->replaceButtons($setting, $chatId, $messageId, self::keyboardFor($alert)['inline_keyboard'] ?? []);
            }

            return;
        }
        $alert = $this->lifecycle->acknowledge($alert, $user, 'Responding (pressed in Telegram).');
        $this->activity->record('telegram.button_responding', $alert, ['chat_hash' => hash('sha256', $chatId)], $user);
        $this->telegram->answerButton($setting, $callbackId, "You are responding to alert #{$alert->id}.");
        if ($messageId) {
            $this->telegram->replaceButtons($setting, $chatId, $messageId, self::keyboardFor($alert)['inline_keyboard'] ?? []);
        }
        $this->telegram->send($setting, $chatId, "\u{1F64B} {$user->full_name} is responding to alert #{$alert->id} (".now()->local()->format('H:i').').');
    }

    private function askForNote(TelegramBotSetting $setting, string $callbackId, string $chatId, string $fromId, User $user, int $alertId): void
    {
        $alert = AlertEvent::query()->with('acknowledgements.user')->find($alertId);
        if (! $user->hasPermission('alert.resolve')) {
            $this->deny($setting, $callbackId, $alert, $user, 'close');

            return;
        }
        if (! $alert || $alert->alert_status === 'Resolved') {
            $this->telegram->answerButton($setting, $callbackId, $this->alreadyText($alert), true);

            return;
        }
        if ($alert->alert_status === 'New') {
            $this->telegram->answerButton($setting, $callbackId, "Press I'm responding first: an alert can be closed only after someone has responded to it.", true);

            return;
        }
        Cache::put($this->noteKey($setting, $chatId, $fromId), $alert->id, now()->addMinutes(self::NOTE_MINUTES));
        $this->telegram->answerButton($setting, $callbackId);
        $this->telegram->send($setting, $chatId, "Closing alert #{$alert->id}. {$user->full_name}, reply with a closing note: what you found and how it was handled. Send /cancel to stop.", ['force_reply' => true, 'selective' => true, 'input_field_placeholder' => 'Closing note']);
    }

    private function finish(TelegramBotSetting $setting, string $callbackId, string $chatId, int $messageId, string $fromId, User $user, string $token, string $choice): void
    {
        $pending = Cache::get($this->confirmKey($token));
        if (! is_array($pending) || (int) $pending['setting_id'] !== $setting->id || $pending['chat_id'] !== $chatId) {
            $this->telegram->answerButton($setting, $callbackId, 'This close request has expired. Press Close on the alert again.', true);

            return;
        }
        if ($pending['from_id'] !== $fromId) {
            $this->telegram->answerButton($setting, $callbackId, 'Only the person who wrote the closing note can confirm it.', true);

            return;
        }
        Cache::forget($this->confirmKey($token));
        if ($messageId) {
            $this->telegram->replaceButtons($setting, $chatId, $messageId, []);
        }
        if ($choice === 'w') {
            $this->telegram->answerButton($setting, $callbackId);
            $this->offerClose($setting, $chatId, $fromId, (int) $pending['alert_id'], $pending['note'], null);

            return;
        }
        if ($choice === 'x') {
            $this->telegram->answerButton($setting, $callbackId, "Cancelled. Alert #{$pending['alert_id']} is still open.");

            return;
        }
        $alert = AlertEvent::query()->with('acknowledgements.user')->find($pending['alert_id']);
        if (! $user->hasPermission('alert.resolve')) {
            $this->deny($setting, $callbackId, $alert, $user, 'close');

            return;
        }
        if (! $alert || $alert->alert_status !== 'Acknowledged') {
            $this->telegram->answerButton($setting, $callbackId, $this->alreadyText($alert), true);

            return;
        }
        $type = $choice === 'f' ? 'False Alarm' : 'Resolved';
        $record = $pending['record'] ?? null;
        $remarks = $record ? ClosingNoteWriter::remarks($record, $pending['note']) : $pending['note'];
        $alert = $this->lifecycle->resolve($alert, $user, $type, $remarks);
        $this->activity->record('telegram.button_closed', $alert, [
            'outcome' => $type,
            'note_written_by' => $record ? 'ai_record_confirmed' : 'person',
            'ai_suggested_outcome' => $record['suggested_outcome'] ?? null,
            'chat_hash' => hash('sha256', $chatId),
        ], $user);
        $this->telegram->answerButton($setting, $callbackId, "Alert #{$alert->id} closed.");
        $this->telegram->send($setting, $chatId, "\u{2705} Alert #{$alert->id} closed as {$type} by {$user->full_name} at ".$alert->resolved_at->local()->format('H:i').".\n".($record ? $remarks : "Note: {$pending['note']}"),
            (int) $chatId > 0 ? TelegramShortcuts::keyboard() : null); // writing the note took the buttons away
    }

    private function deny(TelegramBotSetting $setting, string $callbackId, ?AlertEvent $alert, User $user, string $action): void
    {
        $this->activity->record('telegram.action_denied', $alert ?? $setting, ['action' => $action, 'reason' => 'missing_permission'], $user);
        $this->telegram->answerButton($setting, $callbackId, 'Your SafeLab role is not allowed to '.$action.' alerts.', true);
    }

    private function alreadyText(?AlertEvent $alert): string
    {
        if (! $alert) {
            return 'This alert no longer exists.';
        }
        if ($alert->alert_status === 'Resolved') {
            return "Alert #{$alert->id} is already closed".($alert->resolved_at ? ' ('.$alert->resolved_at->local()->format('H:i').')' : '').'.';
        }
        $who = $alert->acknowledgements->map(fn ($ack) => $ack->user?->full_name)->filter()->join(', ');

        return "Alert #{$alert->id} is already being handled".($who ? " by {$who}" : '').'.';
    }

    /** @return array<string, string> */
    private static function button(string $text, string $data): array
    {
        return ['text' => $text, 'callback_data' => $data];
    }

    private function noteKey(TelegramBotSetting $setting, string $chatId, string $fromId): string
    {
        return "telegram-close-note:{$setting->id}:".hash('sha256', $chatId.'|'.$fromId);
    }

    private function confirmKey(string $token): string
    {
        return 'telegram-close-confirm:'.hash('sha256', $token);
    }
}
