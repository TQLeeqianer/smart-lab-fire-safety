<?php

namespace App\Http\Controllers;

use App\Jobs\AnswerTelegramQuestion;
use App\Jobs\AnswerTelegramVoice;
use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\Assistant\KeywordAssistant;
use App\Services\TelegramActionConfirmationService;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramBotApi;
use App\Services\TelegramShortcuts;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class TelegramWebhookController extends Controller
{
    /** Questions to the AI per chat per hour, the same cap as the BossBuddy bot. Buttons and commands are not counted. */
    public const QUESTIONS_PER_HOUR = 60;

    public function __invoke(
        Request $request,
        TelegramBotSetting $setting,
        TelegramActionConfirmationService $confirmations,
        TelegramAlertButtons $buttons,
        TelegramBotApi $telegram,
    ): JsonResponse {
        abort_unless($setting->is_active, 404);
        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_unless($setting->webhook_secret && hash_equals($setting->webhook_secret, $provided), 401);

        $callback = $request->input('callback_query');
        if (is_array($callback)) {
            $chatId = (string) data_get($callback, 'message.chat.id', '');
            if ($chatId !== '' && $this->isKnownChat($setting, $chatId)) {
                $buttons->press($setting, $callback);
            } else {
                $telegram->answerButton($setting, (string) ($callback['id'] ?? ''), 'This chat is not registered with SafeLab.', true);
            }

            return response()->json(['ok' => true]);
        }

        $chatId = (string) $request->input('message.chat.id', '');
        $fromId = (string) $request->input('message.from.id', $chatId);
        $text = trim((string) $request->input('message.text', ''));
        $voice = $request->input('message.voice') ?? $request->input('message.audio');
        $voice = is_array($voice) && is_string($voice['file_id'] ?? null) ? $voice : null;
        if ($chatId === '' || ($text === '' && ! $voice)) {
            return response()->json(['ok' => true]);
        }
        $shortcut = TelegramShortcuts::match($text);
        $text = $shortcut['question'] ?? $text;
        $markup = null;
        $command = strtolower((string) preg_replace('/@\w+$/', '', (string) strtok($text, ' ')));

        if (! $this->isKnownChat($setting, $chatId)) {
            // Anyone can find a bot, so only chats added in SafeLab hear about alerts.
            $reply = "This chat is not registered with SafeLab. Ask an administrator to add this chat ID: {$chatId}";
        } elseif ($text === '' && $buttons->awaitsNote($setting, $chatId, $fromId)) {
            $reply = 'Please type the closing note, so the record is exact. Send /cancel to stop.';
        } elseif (! $shortcut && ($note = $buttons->takeNote($setting, $chatId, $fromId, $text)) !== null) {
            $reply = $note;
        } elseif (preg_match('/^CONFIRM\s+([A-Z0-9]{8})$/i', $text, $matches)) {
            $reply = $confirmations->confirm($setting, $chatId, $matches[1]);
        } elseif (preg_match('/^(?:\/?ack|acknowledge|respond(?:ing)?(?:\s+to)?)\s+(?:alert\s+)?#?(\d{1,9})$/i', $text, $matches)) {
            // Typed instead of the button: still needs the one-time CONFIRM code, and no AI is involved.
            $reply = $confirmations->request($setting, $chatId, ['action' => 'acknowledge_alert', 'parameters' => ['alert_id' => (int) $matches[1]]]);
        } elseif ($command === '/status') {
            $reply = implode("\n", [
                'SafeLab operational status',
                'Open alerts: '.AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
                'Online sensors: '.SensorNode::query()->where('health_status', 'Online')->count(),
                'Offline sensors: '.SensorNode::query()->where('health_status', 'Offline')->count(),
            ]);
        } elseif ($command === '/call') {
            // BossBuddy's /call: a button that opens the voice call with SafeLab AI (inside Telegram in a private chat).
            if (! BrigadeCaller::canLink()) {
                $reply = 'The voice call needs SafeLab on a public https address. Ask an administrator to start it.';
            } else {
                $url = CallToken::staff(null, TelegramAlertButtons::userFor($fromId)?->id, null, (int) $chatId > 0 ? (string) $chatId : null)->url();
                $button = (int) $chatId > 0 ? ['text' => "\u{1F4DE} Call SafeLab AI", 'web_app' => ['url' => $url]] : ['text' => "\u{1F4DE} Call SafeLab AI", 'url' => $url];
                $telegram->send($setting, $chatId, 'Busy? Call SafeLab AI and ask by voice: open alerts, readings, who is inside, who is on duty. The link works for '.CallToken::STAFF_HOURS.' hours.', ['inline_keyboard' => [[$button]]]);
                $reply = '';
            }
        } elseif (in_array($command, ['/start', '/help', '/menu'], true)) {
            $reply = $command === '/menu' ? 'Tap a button below to ask SafeLab.' : KeywordAssistant::say(KeywordAssistant::language($text), 'help');
            // The buttons stay under the chat from here on. In a group they would cover everybody's keyboard.
            $markup = (int) $chatId > 0 ? TelegramShortcuts::keyboard() : null;
        } elseif (RateLimiter::tooManyAttempts($this->limitKey($setting, $chatId), self::QUESTIONS_PER_HOUR)) {
            $reply = 'This chat has asked '.self::QUESTIONS_PER_HOUR.' questions in the last hour. Please wait a while, or use /status. Alerts and buttons still work.';
        } else {
            RateLimiter::hit($this->limitKey($setting, $chatId), 3600);
            if ($text === '') {
                AnswerTelegramVoice::dispatch($setting->id, $chatId, $fromId, $voice['file_id'], (int) ($voice['duration'] ?? 0), (string) ($voice['mime_type'] ?? 'audio/ogg'), self::repliedAlert($request));

                return response()->json(['ok' => true]);
            }
            AnswerTelegramQuestion::dispatch($setting->id, $chatId, $fromId, mb_substr($text, 0, 2000), self::repliedAlert($request), $shortcut['direct'] ?? false);
            $reply = '';
        }
        if ($reply !== '') {
            $telegram->send($setting, $chatId, $reply, $markup);
        }

        return response()->json(['ok' => true]);
    }

    /** The alert a question is about, when it is a reply to one of the bot's alert messages. */
    public static function repliedAlert(Request $request): ?int
    {
        $original = $request->input('message.reply_to_message');
        if (! is_array($original) || ! data_get($original, 'from.is_bot')) {
            return null;
        }

        return preg_match('/Alert ID: #(\d{1,9})|alert #(\d{1,9})/i', (string) ($original['text'] ?? ''), $m) ? (int) ($m[1] ?: $m[2]) : null;
    }

    private function isKnownChat(TelegramBotSetting $setting, string $chatId): bool
    {
        return ($setting->default_chat_id && hash_equals((string) $setting->default_chat_id, $chatId))
            || NotificationRecipient::query()->where('telegram_chat_id', $chatId)->where('is_active', true)->exists();
    }

    private function limitKey(TelegramBotSetting $setting, string $chatId): string
    {
        return "telegram-assistant:{$setting->id}:".hash('sha256', $chatId);
    }
}
