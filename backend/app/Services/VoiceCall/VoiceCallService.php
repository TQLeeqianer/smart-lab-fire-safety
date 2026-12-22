<?php

namespace App\Services\VoiceCall;

use App\Models\AlertEvent;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\Assistant\SafetyAssistant;
use App\Services\TelegramBotApi;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;

use function Illuminate\Support\defer;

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

    /** What the call says in each language (BossBuddy's call lines, in SafeLab's words). */
    private const SAY = [
        'bye' => ['en' => 'Thank you. SafeLab is ending the call. Goodbye.', 'zh' => '好的，SafeLab 先挂电话了，再见。', 'ms' => 'Terima kasih. SafeLab tamatkan panggilan. Selamat tinggal.'],
        'unclear' => ['en' => 'Sorry, I did not catch that. Please say it again.', 'zh' => '不好意思，我没听清楚，请再讲一次。', 'ms' => 'Maaf, saya tak dengar jelas. Sila cakap sekali lagi.'],
        'lang' => ['en' => 'OK, I will speak English now.', 'zh' => '好的，我现在开始讲中文。', 'ms' => 'Baik, saya cakap Bahasa Melayu sekarang.'],
        'note' => ['en' => "\u{1F4DE} On the call you asked", 'zh' => "\u{1F4DE} 通话中你问", 'ms' => "\u{1F4DE} Dalam panggilan anda tanya"],
    ];

    /**
     * @param  list<array{role: string, text: string}>  $history
     * @param  string|null  $lang  the language chosen on this call (en, zh, ms), or null to follow the speaker
     * @return array{status: int, error?: string, heard?: string, unsure?: bool, unclear?: bool, reply?: string, speak?: string, audio?: list<string>|null, hangUp?: bool, langSwitched?: bool, lang?: ?string}
     */
    public function turn(CallToken $token, bool $start, ?string $text, ?UploadedFile $audio, array $history, ?string $lang = null): array
    {
        $lang = in_array($lang, ['en', 'zh', 'ms'], true) ? $lang : null;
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

            return $this->say($say, $say, $groqKey, ['lang' => $lang]);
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
                $result = $this->speech->transcribe($groqKey, (string) file_get_contents($audio->getRealPath()), (string) $audio->getMimeType(), $lang);
            } catch (\Throwable $exception) {
                report($exception);

                return ['status' => 502, 'error' => 'I could not hear that. Please try again.'];
            }
            if (! $result['ok']) {
                $say = self::SAY['unclear'][$lang ?? 'en'];

                return $this->say($say, $say, $groqKey, ['heard' => $result['text'], 'unclear' => true, 'lang' => $lang]);
            }
            [$question, $heard, $unsure] = [$result['text'], $result['text'], $result['unsure']];
        } else {
            $question = trim(mb_substr((string) $text, 0, 500));
            if ($question === '') {
                return ['status' => 400, 'error' => 'Say or type something first.'];
            }
        }

        // "Bye" / "hang up" / "挂电话": say goodbye; the page then ends the call.
        if (self::isGoodbye($question)) {
            $say = self::SAY['bye'][$lang ?? self::languageOf($question)];

            return $this->say($say, $say, $groqKey, ['heard' => $heard, 'unsure' => $unsure, 'hangUp' => true, 'lang' => $lang]);
        }

        // "Can you speak Chinese?" / "讲英文" / "cakap Melayu": switch the call's language and say so in it.
        // The page then asks the last question again, so its answer comes in the new language.
        if ($asked = self::languageRequest($question)) {
            $say = self::SAY['lang'][$asked];

            return $this->say($say, $say, $groqKey, ['heard' => $heard, 'unsure' => $unsure, 'langSwitched' => true, 'lang' => $asked]);
        }

        $answer = $this->assistant->answer($question, $user, SafetyAssistant::modelFor($setting, call: true), $setting, null, $alert?->id, [
            'mode' => $token->mode,
            'history' => $history,
            'lang' => $lang,
        ]);
        // Each answer is also kept in the Telegram chat the call was opened from, as the call record.
        if ($token->chatId && $setting?->bot_token) {
            $note = self::SAY['note'][$lang ?? self::languageOf($question)].': "'.mb_substr($question, 0, 200)."\"\n\n".$answer['text'];
            defer(function () use ($setting, $token, $note): void {
                try {
                    app(TelegramBotApi::class)->send($setting, (string) $token->chatId, $note);
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        }

        return $this->say($answer['text'], null, $groqKey, ['heard' => $heard, 'unsure' => $unsure, 'lang' => $lang]);
    }

    /** "Bye", "hang up", "挂电话", "letak telefon": the person wants to end the call. Short messages only. */
    public static function isGoodbye(string $text): bool
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 40) {
            return false;
        }

        return (bool) preg_match('/\b(?:hang\s*(?:up|out)|end\s+(?:the\s+)?call|stop\s+(?:the\s+)?call|bye(?:\s*bye)?|goodbye|good bye|that\'?s\s+all)\b/iu', $text)
            || (bool) preg_match('/挂电话|挂掉|挂了|掛電話|掛掉|结束通话|結束通話|再见|再見|拜拜|没事了|沒事了/u', $text)
            || (bool) preg_match('/\b(?:letak\s+(?:telefon|phone|fon)|tutup\s+(?:telefon|panggilan)|tamat(?:kan)?\s+panggilan|selamat\s+tinggal)\b/iu', $text);
    }

    /**
     * The language the person asked the call to switch to (en, zh or ms), or null. Code only and short messages only
     * (BossBuddy's rule), so "Chinese lab fire last week?" never switches anything.
     */
    public static function languageRequest(string $text): ?string
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 60) {
            return null;
        }
        $verbEn = '(?:speak|talk|reply|answer|respond|use|switch|change|chat|say it)';
        $verbZh = '(?:讲|講|说|說|用|换成|換成|改成|转成|轉成|换|改)';
        $rules = [
            'zh' => ["/\b{$verbEn}\b[^.?!]{0,20}\b(?:chinese|mandarin)\b/iu", "/{$verbZh}\s*(?:中文|华语|華語|普通话|普通話|国语|國語|华文|華文)/u", '/\b(?:cakap|guna|balas|tukar)\b[^.?!]{0,15}\b(?:cina|mandarin)\b/iu'],
            'en' => ["/\b{$verbEn}\b[^.?!]{0,20}\benglish\b/iu", "/{$verbZh}\s*(?:英文|英语|英語)/u", '/\b(?:cakap|guna|balas|tukar)\b[^.?!]{0,15}\b(?:english|inggeris|bi)\b/iu'],
            'ms' => ["/\b{$verbEn}\b[^.?!]{0,20}\b(?:malay|bahasa(?: melayu)?|bm)\b/iu", "/{$verbZh}\s*(?:马来文|馬來文|马来语|馬來語|国文)/u", '/\b(?:cakap|guna|balas|tukar)\b[^.?!]{0,15}\b(?:melayu|bm)\b/iu'],
        ];
        foreach ($rules as $lang => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $text)) {
                    return $lang;
                }
            }
        }

        return null;
    }

    /** Chinese when the text has Chinese characters, Malay for a few common Malay words, else English. */
    private static function languageOf(string $text): string
    {
        return match (true) {
            (bool) preg_match('/\p{Han}/u', $text) => 'zh',
            (bool) preg_match('/\b(?:anda|saya|boleh|tidak|terima kasih|selamat|panggilan|telefon)\b/iu', $text) => 'ms',
            default => 'en',
        };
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
