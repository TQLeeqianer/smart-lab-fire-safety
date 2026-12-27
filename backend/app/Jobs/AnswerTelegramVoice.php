<?php

namespace App\Jobs;

use App\Models\TelegramBotSetting;
use App\Services\Assistant\SafetyAssistant;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramBotApi;
use App\Services\TelegramReplySender;
use App\Services\VoiceCall\GroqSpeech;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Answers a Telegram voice message: Groq Whisper writes it down, then the same assistant as a typed question answers.
 * The reply starts with what was heard, so the person can see a mishearing. A voice message can only ask; it never
 * presses a button, confirms a code or writes a closing note.
 */
class AnswerTelegramVoice implements ShouldQueue
{
    use Queueable;

    /** Longer messages are not questions, and take too long to answer. */
    public const MAX_SECONDS = 60;

    private const SAY = [
        'no_key' => "I cannot listen to voice messages yet. Please type your question, or send /status.\n我现在还听不了语音，请打字问我。",
        'too_long' => "That voice message is too long. Please keep it under 60 seconds, or type your question.\n语音太长了，请讲短于 60 秒，或打字问我。",
        'unclear' => "Sorry, I did not catch that. Please say it again, or type your question.\n不好意思，我没听清楚，请再讲一次，或打字问我。",
        'failed' => "I could not process that voice message. Please type your question, or send /status.\n这段语音处理不了，请打字问我。",
    ];

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(
        public readonly int $settingId,
        public readonly string $chatId,
        public readonly string $fromId,
        public readonly string $fileId,
        public readonly int $seconds,
        public readonly string $mime = 'audio/ogg',
        public readonly ?int $aboutAlert = null,
    ) {}

    public function handle(SafetyAssistant $assistant, TelegramBotApi $telegram, GroqSpeech $speech, TelegramReplySender $replies): void
    {
        $setting = TelegramBotSetting::query()->active()->find($this->settingId);
        if (! $setting) {
            return;
        }
        if (! $setting->groq_api_key || $this->seconds > self::MAX_SECONDS) {
            $telegram->send($setting, $this->chatId, self::SAY[$setting->groq_api_key ? 'too_long' : 'no_key']);

            return;
        }
        $telegram->typing($setting, $this->chatId);
        try {
            $heard = $speech->transcribe($setting->groq_api_key, $telegram->download($setting, $this->fileId), $this->mime);
        } catch (\Throwable $exception) {
            // Only the type: the message of a failed request can hold the bot token.
            Log::warning('A Telegram voice message could not be processed.', ['error' => $exception::class, 'code' => $exception->getCode()]);
            $telegram->send($setting, $this->chatId, self::SAY['failed']);

            return;
        }
        if (! $heard['ok']) {
            $telegram->send($setting, $this->chatId, self::SAY['unclear']);

            return;
        }
        $question = mb_substr($heard['text'], 0, 2000);
        $answer = $assistant->answer($question, TelegramAlertButtons::userFor($this->fromId), SafetyAssistant::modelFor($setting), $setting, $this->chatId, $this->aboutAlert);
        $replies->send($setting, $this->chatId, $question, $answer, "\u{1F3A4} \u{201C}".mb_substr($question, 0, 300)."\u{201D}\n\n");
    }
}
