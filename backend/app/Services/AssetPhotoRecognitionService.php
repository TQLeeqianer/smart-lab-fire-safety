<?php

namespace App\Services;

use App\Models\TelegramBotSetting;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Asks Gemini which preset 3D shape and colour best match a photo of a real item. */
final class AssetPhotoRecognitionService
{
    /** @return array{object: string, shape: string, color: string}|array{error: string} */
    public function recognize(string $imagePath, string $mimeType): array
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->gemini_api_key) {
            return ['error' => 'Gemini is not configured in Settings. Choose the 3D shape manually.'];
        }

        $shapes = collect(AssetAppearanceService::SHAPES)->map(fn (string $label, string $key): string => "{$key} ({$label})")->implode(', ');
        $instruction = implode(' ', [
            'You classify a photo of one laboratory item for a simple 3D room view.',
            "Pick the closest shape from this list only: {$shapes}.",
            'Return JSON only with object (a short English name of the item), shape (one key from the list) and color (the main colour as #RRGGBB).',
        ]);
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $instruction]]],
            'contents' => [[
                'role' => 'user',
                'parts' => [['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode((string) file_get_contents($imagePath))]]],
            ]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ];
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$setting->gemini_model}:generateContent?key={$setting->gemini_api_key}";

        try {
            $response = Http::timeout(25)->post($url, $payload)->throw();
        } catch (Throwable) {
            return ['error' => 'The photo could not be recognised right now. Choose the 3D shape manually.'];
        }

        $result = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true);
        $shape = is_array($result) ? ($result['shape'] ?? null) : null;
        if (! is_string($shape) || ! isset(AssetAppearanceService::SHAPES[$shape])) {
            return ['error' => 'The photo did not match a known shape. Choose the 3D shape manually.'];
        }

        return [
            'object' => mb_substr(trim((string) ($result['object'] ?? 'Item')), 0, 60) ?: 'Item',
            'shape' => $shape,
            'color' => app(AssetAppearanceService::class)->validColor($result['color'] ?? null) ?? AssetAppearanceService::SHAPE_COLORS[$shape],
        ];
    }
}
