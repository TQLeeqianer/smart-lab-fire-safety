<?php

namespace App\Services;

use App\Models\TelegramBotSetting;
use Illuminate\Support\Facades\Http;

class GeminiAssistantService
{
    /** @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function interpret(string $message, array $context): array
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->firstOrFail();
        if (! $setting->gemini_api_key) {
            return ['type' => 'denied', 'message' => 'Gemini is not configured for this bot.'];
        }
        $instruction = implode(' ', [
            'You are Ason, the SafeLab operational assistant.',
            'Return JSON only with type answer or action, message, action, and parameters.',
            'Never resolve incidents, change thresholds, delete users, or declare any area safe.',
            'Allowed action is acknowledge_alert only and it still requires server confirmation.',
        ]);
        $userContext = json_encode(
            ['message' => $message, 'context' => $context],
            JSON_UNESCAPED_SLASHES,
        );
        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $instruction]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [['text' => $userContext]],
            ]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
            ],
        ];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$setting->gemini_model}:generateContent?key={$setting->gemini_api_key}";
        $response = Http::timeout(12)->post($url, $payload)->throw();
        $text = data_get($response->json(), 'candidates.0.content.parts.0.text', '{}');
        $result = json_decode((string) $text, true);
        if (! is_array($result)) {
            return ['type' => 'denied', 'message' => 'I could not safely interpret that request.'];
        }
        $forbidden = ['resolve_alert', 'change_threshold', 'delete_user', 'declare_safe'];
        if (($result['type'] ?? null) === 'action' && in_array($result['action'] ?? '', $forbidden, true)) {
            return ['type' => 'denied', 'message' => 'That action is blocked by SafeLab safety policy.'];
        }
        if (($result['type'] ?? null) === 'action' && ($result['action'] ?? null) !== 'acknowledge_alert') {
            return ['type' => 'denied', 'message' => 'That action is not on the SafeLab allowlist.'];
        }

        return $result;
    }
}
