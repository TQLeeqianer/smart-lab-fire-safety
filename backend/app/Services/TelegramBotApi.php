<?php

namespace App\Services;

use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Support\Facades\Http;

/** The few Telegram Bot API calls the webhook needs. */
class TelegramBotApi
{
    /** @param array<string, mixed>|null $markup */
    public function send(TelegramBotSetting $setting, string $chatId, string $text, ?array $markup = null): void
    {
        Http::timeout(5)->post($this->url($setting, 'sendMessage'), array_filter([
            'chat_id' => $chatId,
            'text' => $text,
            'reply_markup' => self::withCallButton($setting, $chatId, $markup),
        ], fn ($value) => $value !== null))->throw();
    }

    public function sendPhoto(TelegramBotSetting $setting, string $chatId, string $png, string $caption): void
    {
        Http::timeout(20)->attach('photo', $png, 'readings.png', ['Content-Type' => 'image/png'])
            ->post($this->url($setting, 'sendPhoto'), ['chat_id' => $chatId, 'caption' => mb_substr($caption, 0, 1000)])->throw();
    }

    /** The bytes of a file a person sent to the bot, such as a voice message. */
    public function download(TelegramBotSetting $setting, string $fileId): string
    {
        $path = (string) Http::timeout(10)->get($this->url($setting, 'getFile'), ['file_id' => $fileId])->throw()->json('result.file_path');
        throw_if($path === '', \RuntimeException::class, 'Telegram gave no file path.');

        return Http::timeout(20)->get("https://api.telegram.org/file/bot{$setting->bot_token}/{$path}")->throw()->body();
    }

    /** Shows "typing..." while the assistant works. */
    public function typing(TelegramBotSetting $setting, string $chatId): void
    {
        rescue(fn () => Http::timeout(5)->post($this->url($setting, 'sendChatAction'), ['chat_id' => $chatId, 'action' => 'typing']), report: false);
    }

    public function answerButton(TelegramBotSetting $setting, string $callbackId, ?string $text = null, bool $popup = false): void
    {
        rescue(fn () => Http::timeout(5)->post($this->url($setting, 'answerCallbackQuery'), array_filter([
            'callback_query_id' => $callbackId,
            'text' => $text,
            'show_alert' => $popup ?: null,
        ], fn ($value) => $value !== null)), report: false);
    }

    /** @param list<list<array<string, string>>> $rows */
    public function replaceButtons(TelegramBotSetting $setting, string $chatId, int $messageId, array $rows): void
    {
        rescue(fn () => Http::timeout(5)->post($this->url($setting, 'editMessageReplyMarkup'), [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => ['inline_keyboard' => $rows],
        ]), report: false);
    }

    /**
     * Like BossBuddy: every message to a SafeLab chat ends with "Call SafeLab AI", which opens the voice call (inside
     * Telegram in a private chat, as a link in a group). Left out for chats SafeLab does not know (the link reads
     * SafeLab data), when a message already has a call button, and when there is no public https address.
     *
     * @param  array<string, mixed>|null  $markup
     * @return array<string, mixed>|null
     */
    public static function withCallButton(TelegramBotSetting $setting, string $chatId, ?array $markup): ?array
    {
        if (($markup !== null && ! isset($markup['inline_keyboard'])) || ! BrigadeCaller::canLink()) {
            return $markup;
        }
        $rows = $markup['inline_keyboard'] ?? [];
        foreach ($rows as $row) {
            foreach ($row as $button) {
                if (isset($button['web_app']) || str_contains((string) ($button['url'] ?? ''), '/call?t=')) {
                    return $markup;
                }
            }
        }
        $known = ($setting->default_chat_id && hash_equals((string) $setting->default_chat_id, $chatId))
            || NotificationRecipient::query()->where('telegram_chat_id', $chatId)->where('is_active', true)->exists();
        if (! $known) {
            return $markup;
        }
        $private = (int) $chatId > 0;
        $url = CallToken::staff(null, $private ? TelegramAlertButtons::userFor($chatId)?->id : null, null, $private ? $chatId : null)->url();
        $rows[] = [$private ? ['text' => "\u{1F4DE} Call SafeLab AI", 'web_app' => ['url' => $url]] : ['text' => "\u{1F4DE} Call SafeLab AI", 'url' => $url]];

        return ['inline_keyboard' => $rows];
    }

    private function url(TelegramBotSetting $setting, string $method): string
    {
        return "https://api.telegram.org/bot{$setting->bot_token}/{$method}";
    }
}
