<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * The buttons under each alert message. "I'm responding" records who is going, the same as the button in the app.
 * "Close" asks for a closing note first, shows it back with Resolved / False alarm / Cancel, and only closes the
 * alert when the same person presses one of those. The AI never presses these: they are plain code.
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
        return match ($alert->alert_status) {
            'New' => ['inline_keyboard' => [[self::button("\u{1F64B} I'm responding", "ack:{$alert->id}"), self::button("\u{2705} Close", "close:{$alert->id}")]]],
            'Acknowledged' => ['inline_keyboard' => [[self::button("\u{2705} Close", "close:{$alert->id}")]]],
            default => null,
        };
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
        } elseif (preg_match('/^fin:([A-Za-z0-9]{12}):([rfx])$/', $data, $m)) {
            $this->finish($setting, $callbackId, $chatId, $messageId, $fromId, $user, $m[1], $m[2]);
        } else {
            $this->telegram->answerButton($setting, $callbackId, 'This button is no longer used.');
        }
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
        $token = Str::random(12);
        Cache::put($this->confirmKey($token), [
            'setting_id' => $setting->id, 'chat_id' => $chatId, 'from_id' => $fromId, 'alert_id' => (int) $alertId, 'note' => mb_substr($note, 0, 1000),
        ], now()->addMinutes(self::NOTE_MINUTES));

        $this->telegram->send($setting, $chatId, "Close alert #{$alertId} with this note?\n\n\u{201C}".mb_substr($note, 0, 1000)."\u{201D}\n\nPick how it ended:", ['inline_keyboard' => [[
            self::button("\u{2705} Resolved", "fin:{$token}:r"),
            self::button("\u{26AA} False alarm", "fin:{$token}:f"),
            self::button("\u{2716} Cancel", "fin:{$token}:x"),
        ]]]);

        return '';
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
        $alert = $this->lifecycle->resolve($alert, $user, $type, $pending['note']);
        $this->activity->record('telegram.button_closed', $alert, ['outcome' => $type, 'chat_hash' => hash('sha256', $chatId)], $user);
        $this->telegram->answerButton($setting, $callbackId, "Alert #{$alert->id} closed.");
        $this->telegram->send($setting, $chatId, "\u{2705} Alert #{$alert->id} closed as {$type} by {$user->full_name} at ".$alert->resolved_at->local()->format('H:i').".\nNote: {$pending['note']}");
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
