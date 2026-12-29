<?php

namespace App\Jobs;

use App\Models\TelegramBotSetting;
use App\Services\Assistant\SafetyAssistant;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramBotApi;
use App\Services\TelegramReplySender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Answers a free-text question outside the webhook request. The AI may need a few calls, and Telegram resends a
 * webhook that is slow to reply, which would answer the same question twice.
 */
class AnswerTelegramQuestion implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(
        public readonly int $settingId,
        public readonly string $chatId,
        public readonly string $fromId,
        public readonly string $question,
        public readonly ?int $aboutAlert = null,
        /** Answered by code from the database, without waiting for the AI. */
        public readonly bool $direct = false,
    ) {}

    public function handle(SafetyAssistant $assistant, TelegramBotApi $telegram, TelegramReplySender $replies): void
    {
        $setting = TelegramBotSetting::query()->active()->find($this->settingId);
        if (! $setting) {
            return;
        }
        $telegram->typing($setting, $this->chatId);
        $answer = $assistant->answer($this->question, TelegramAlertButtons::userFor($this->fromId), $this->direct ? null : SafetyAssistant::modelFor($setting), $setting, $this->chatId, $this->aboutAlert);
        $replies->send($setting, $this->chatId, $this->question, $answer);
    }
}
