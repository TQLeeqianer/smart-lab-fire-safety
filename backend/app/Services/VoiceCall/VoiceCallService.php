<?php

namespace App\Services\VoiceCall;

use App\Models\AlertEvent;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\Assistant\SafetyAssistant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One turn of the AI call, built like BossBuddy's /call: the person speaks, Groq Whisper (or the phone itself)
 * turns it into text, the same SafeLab assistant as Telegram answers it with the same tools and fact check, and the
 * answer is read out loud. The first turn is the call script, written by code.
 */
class VoiceCallService
{
    /** Turns per call link per hour; the Telegram assistant allows 60 questions an hour too. */
    public const TURNS_PER_HOUR = 60;

    public function __construct(
        private readonly SafetyAssistant $assistant,
        private readonly CallScript $script,
        private readonly GroqSpeech $speech,
    ) {}

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @return array{status: int, error?: string, heard?: string, unsure?: bool, reply?: string, speak?: string, audio?: list<string>|null, hangUp?: bool}
     */
    public function turn(CallToken $token, bool $start, ?string $text, ?UploadedFile $audio, array $history): array
    {
        $alert = $token->alertId ? AlertEvent::query()->with('sensorNode.area')->find($token->alertId) : null;
        if ($token->mode === CallToken::BRIGADE && ! $alert) {
            return ['status' => 404, 'error' => 'This alert no longer exists.'];
        }
        $user = $token->userId ? User::query()->with('role')->find($token->userId) : null;
        if ($token->userId && (! $user || $user->user_status !== 'Active')) {
            return ['status' => 403, 'error' => 'This account can no longer use SafeLab.'];
        }
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        $groqKey = $setting?->groq_api_key;

        if ($start) {
            $say = $token->mode === CallToken::BRIGADE ? $this->script->brigade($alert) : $this->script->staff($alert);

            return $this->say($say, $say, $groqKey);
        }

        $limitKey = 'voice-call:'.hash('sha256', $token->sign());
        if (RateLimiter::tooManyAttempts($limitKey, self::TURNS_PER_HOUR)) {
            return ['status' => 429, 'error' => 'This call has asked a lot of questions this hour. Please wait a while.'];
        }
        RateLimiter::hit($limitKey, 3600);

        $heard = null;
        $unsure = false;
        if ($audio) {
            if (! $groqKey) {
                return ['status' => 503, 'error' => 'Speech to text is not set up. Type the question instead.'];
            }
            try {
                $result = $this->speech->transcribe($groqKey, (string) file_get_contents($audio->getRealPath()), (string) $audio->getMimeType());
            } catch (\Throwable $exception) {
                report($exception);

                return ['status' => 502, 'error' => 'I could not hear that. Please try again.'];
            }
            if (! $result['ok']) {
                return $this->say('Sorry, I did not catch that. Please say it again.', null, $groqKey, ['heard' => $result['text']]);
            }
            [$question, $heard, $unsure] = [$result['text'], $result['text'], $result['unsure']];
        } else {
            $question = trim(mb_substr((string) $text, 0, 500));
            if ($question === '') {
                return ['status' => 400, 'error' => 'Say or type something first.'];
            }
        }

        if (self::isGoodbye($question)) {
            return $this->say('Thank you. SafeLab is ending the call. Goodbye.', null, $groqKey, ['heard' => $heard, 'hangUp' => true]);
        }

        $answer = $this->assistant->answer($question, $user, SafetyAssistant::modelFor($setting), $setting, null, $alert?->id, [
            'mode' => $token->mode,
            'history' => $history,
        ]);

        return $this->say($answer['text'], null, $groqKey, ['heard' => $heard, 'unsure' => $unsure]);
    }

    /** "Bye", "hang up", "挂电话", "terima kasih, bye": the AI says goodbye and the page ends the call. */
    public static function isGoodbye(string $text): bool
    {
        return (bool) preg_match('/^\W*(?:ok(?:ay)?[,\s]*)?(?:thanks?(?: you)?[,\s]*)?(?:bye|goodbye|good bye|hang up|end (?:the )?call|that\'?s all)\b|挂电话|挂了|拜拜|再见|selamat tinggal|terima kasih,?\s*bye/iu', trim($text));
    }

    /** Text that reads well out loud: no emoji, bullets, "#12" or line breaks. */
    public static function speakable(string $text): string
    {
        $text = (string) preg_replace('/\p{Extended_Pictographic}\x{FE0F}?/u', '', $text);
        $text = (string) preg_replace('/^\s*(?:[•*\-]|\d+\.)\s*/mu', '', $text);
        $text = (string) preg_replace('/#(\d+)/', 'alert $1', $text);
        $text = (string) preg_replace(['/\*\*|__|`/', '/^#+\s+/m'], '', $text);
        $text = (string) preg_replace('/\balert alert\b/i', 'alert', $text);
        $text = (string) preg_replace('/\s*\n+\s*/', '. ', $text);
        $text = (string) preg_replace(['/\.\s*\./', '/\s{2,}/'], ['.', ' '], $text);

        return trim($text);
    }

    /** @param array<string, mixed> $extra */
    private function say(string $reply, ?string $speak, ?string $groqKey, array $extra = []): array
    {
        $speak ??= self::speakable($reply);

        return [
            'status' => 200,
            'reply' => $reply,
            'speak' => $speak,
            'audio' => $groqKey ? $this->speech->speak($groqKey, $speak) : null,
            ...array_filter($extra, fn ($value) => $value !== null && $value !== false),
        ];
    }
}
