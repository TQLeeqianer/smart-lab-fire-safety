<?php

namespace App\Services\VoiceCall;

use Illuminate\Support\Facades\Http;

/**
 * Speech for the AI call, the same services BossBuddy's /call uses:
 * - speech to text: Groq Whisper (https://console.groq.com/docs/speech-to-text), with a confidence gate;
 * - a natural English voice: Groq Orpheus (https://console.groq.com/docs/text-to-speech/orpheus), at most
 *   200 characters a request.
 * Without a Groq key the call page uses the phone's own speech recognition and voice instead.
 */
class GroqSpeech
{
    public const STT_MODEL = 'whisper-large-v3-turbo';

    public const TTS_MODEL = 'canopylabs/orpheus-v1-english';

    public const TTS_VOICE = 'troy';

    public const TTS_MAX = 200;

    /** Helps Whisper spell lab and fire words (Groq allows up to 224 tokens of prompt). */
    public const HINT = 'SafeLab fire alert. Chemistry Lab, gas cylinder, solvent, extinguisher, CO2, dry powder, roll call, Bomba, '
        .'how many people inside, which floor, is it getting worse. Berapa orang di dalam? 里面有几个人？';

    private const BASE = 'https://api.groq.com/openai/v1';

    /**
     * @return array{text: string, ok: bool, unsure: bool}
     *
     * @throws \Throwable when Groq cannot be reached
     */
    public function transcribe(string $apiKey, string $audio, string $mime, ?string $language = null): array
    {
        $extension = match (true) {
            str_contains($mime, 'mp4'), str_contains($mime, 'm4a'), str_contains($mime, 'aac') => 'm4a',
            str_contains($mime, 'ogg') => 'ogg',
            str_contains($mime, 'wav') => 'wav',
            default => 'webm',
        };
        $response = Http::timeout(30)->withToken($apiKey)
            ->attach('file', $audio, "voice.{$extension}", ['Content-Type' => $mime ?: 'audio/webm'])
            ->post(self::BASE.'/audio/transcriptions', [
                'model' => self::STT_MODEL,
                'response_format' => 'verbose_json',
                'temperature' => '0',
                'prompt' => self::HINT,
                // A chosen Chinese or Malay is passed on (BossBuddy does the same); English is left to Whisper.
                ...(in_array($language, ['zh', 'ms'], true) ? ['language' => $language] : []),
            ])->throw();

        return self::gate((array) $response->json());
    }

    /**
     * Decides whether a transcription is clear enough to act on (BossBuddy's gate): a clear average log
     * probability passes, a middling one passes as "not sure", a low one or no speech asks the person to repeat.
     *
     * @param  array<string, mixed>  $result  Groq verbose_json
     * @return array{text: string, ok: bool, unsure: bool}
     */
    public static function gate(array $result): array
    {
        $text = trim((string) ($result['text'] ?? ''));
        $segments = collect($result['segments'] ?? []);
        $weight = fn (array $s) => max(1, mb_strlen((string) ($s['text'] ?? '')));
        $total = max(1, $segments->sum($weight));
        $logprob = $segments->isEmpty() ? -1.0 : $segments->sum(fn (array $s) => ($s['avg_logprob'] ?? -1) * $weight($s)) / $total;
        $noSpeech = $segments->isEmpty() ? 1.0 : (float) $segments->max(fn (array $s) => $s['no_speech_prob'] ?? 0);
        $ok = mb_strlen((string) preg_replace('/[^\p{L}\p{N}]/u', '', $text)) >= 2
            && ! ($noSpeech > 0.6 && $logprob < -0.3)
            && $logprob >= -1.0;

        return ['text' => $text, 'ok' => $ok, 'unsure' => $ok && $logprob < -0.6];
    }

    /**
     * WAV clips (base64), one per piece of text, in order; null for text that is not English or when Groq fails,
     * and the page then reads it with the phone's own voice.
     *
     * @return list<string>|null
     */
    public function speak(string $apiKey, string $text): ?array
    {
        if (trim($text) === '' || ! self::isEnglish($text)) {
            return null;
        }
        try {
            return collect(self::chunks($text))->take(10)->map(function (string $input) use ($apiKey): string {
                $response = Http::timeout(15)->withToken($apiKey)->post(self::BASE.'/audio/speech', [
                    'model' => self::TTS_MODEL,
                    'voice' => self::TTS_VOICE,
                    'input' => $input,
                    'response_format' => 'wav',
                ])->throw();

                return base64_encode($response->body());
            })->values()->all();
        } catch (\Throwable $exception) {
            report($exception);

            return null;
        }
    }

    public static function isEnglish(string $text): bool
    {
        return ! preg_match('/[^\x00-\x7F’‘“”–—…·°×]/u', $text)
            && ! preg_match('/\b(anda|boleh|tidak|sudah|dengan|saya|orang|bilik|tingkat|kebakaran)\b/i', $text);
    }

    /**
     * Pieces of at most TTS_MAX characters, cut at sentence ends first, then commas, then spaces.
     *
     * @return list<string>
     */
    public static function chunks(string $text, int $max = self::TTS_MAX): array
    {
        $out = [];
        $current = '';
        foreach (preg_split('/(?<=[.!?])\s+/', trim((string) preg_replace('/\s+/', ' ', $text))) as $sentence) {
            while (mb_strlen($sentence) > $max) {
                $head = mb_substr($sentence, 0, $max);
                $cut = max((int) mb_strrpos($head, ', '), (int) mb_strrpos($head, ' '));
                $at = $cut > $max / 3 ? $cut + 1 : $max;
                if ($current !== '') {
                    $out[] = $current;
                    $current = '';
                }
                $out[] = trim(mb_substr($sentence, 0, $at));
                $sentence = trim(mb_substr($sentence, $at));
            }
            if ($sentence === '') {
                continue;
            }
            if ($current !== '' && mb_strlen($current) + 1 + mb_strlen($sentence) > $max) {
                $out[] = $current;
                $current = $sentence;
            } else {
                $current = $current === '' ? $sentence : "{$current} {$sentence}";
            }
        }
        if ($current !== '') {
            $out[] = $current;
        }

        return array_values(array_filter($out, fn ($piece) => $piece !== ''));
    }
}
