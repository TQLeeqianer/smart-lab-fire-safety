<?php

namespace App\Services;

use App\Models\TelegramBotSetting;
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
            'reply_markup' => $markup,
        ], fn ($value) => $value !== null))->throw();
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

    private function url(TelegramBotSetting $setting, string $method): string
    {
        return "https://api.telegram.org/bot{$setting->bot_token}/{$method}";
    }
}
