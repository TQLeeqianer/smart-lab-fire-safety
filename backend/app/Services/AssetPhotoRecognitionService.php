<?php

namespace App\Services;

use Anthropic\Client;
use Anthropic\Messages\Base64ImageSource;
use Anthropic\Messages\ImageBlockParam;
use App\Models\AssetType;
use App\Models\TelegramBotSetting;
use App\Services\Assistant\ClaudeChatModel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Client\ClientInterface;
use Throwable;

/**
 * Looks at a photo of one real item and suggests how to record it: which existing equipment kind it is
 * (if any), a name, the 3D shape and colour, a category and a default fire risk. Uses the AI provider chosen
 * in Settings (Claude by default); the other provider is used only when the chosen one has no key.
 */
final class AssetPhotoRecognitionService
{
    public const CATEGORIES = ['Chemical', 'Laboratory Equipment', 'Electrical / IT', 'Safety Equipment', 'General'];

    public const RISKS = ['Low', 'Medium', 'High', 'Critical'];

    /** Images above this size are shrunk first, so a phone photo stays under the AI's image limit. */
    private const MAX_IMAGE_BYTES = 3_500_000;

    /** @param ClientInterface|null $transporter only for tests */
    public function __construct(private readonly ?ClientInterface $transporter = null) {}

    /**
     * @return array{object: string, shape: string, color: string, category: string, risk: string, existing: string|null, reason: string, provider: string}|array{error: string}
     */
    public function recognize(string $imagePath, string $mimeType): array
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        $claude = $setting?->anthropic_api_key ? 'claude' : null;
        $gemini = $setting?->gemini_api_key ? 'gemini' : null;
        $provider = ($setting?->ai_provider ?? 'claude') === 'gemini' ? ($gemini ?? $claude) : ($claude ?? $gemini);
        if (! $provider) {
            return ['error' => 'No AI key is saved in Settings, so the photo cannot be recognised. Choose the kind and 3D shape yourself.'];
        }

        [$bytes, $mimeType] = $this->prepareImage($imagePath, $mimeType);
        $kinds = AssetType::query()->where('is_active', true)->orderBy('name')->pluck('name')->all();

        try {
            $result = $provider === 'claude'
                ? $this->askClaude($setting, $bytes, $mimeType, $kinds)
                : $this->askGemini($setting, $bytes, $mimeType, $kinds);
        } catch (Throwable $e) {
            Log::warning('Asset photo recognition failed', ['provider' => $provider, 'error' => $e->getMessage()]);

            return ['error' => 'The photo could not be recognised right now. Choose the kind and 3D shape yourself.'];
        }

        return $this->clean($result, $kinds, $provider);
    }

    /** @param list<string> $kinds */
    private function instruction(array $kinds): string
    {
        $shapes = collect(AssetAppearanceService::SHAPES)->map(fn (string $label, string $key): string => "{$key} ({$label})")->implode(', ');
        $known = $kinds === [] ? 'none yet' : implode('; ', $kinds);

        return implode("\n", [
            'You help a laboratory fire-safety system record one item from a photo, so it can be placed in a 3D model of the room.',
            'Look at the main item in the photo and answer with:',
            '- object: a short English name for the item, in Title Case (for example "Gas Cylinder", "Hot Plate Stirrer").',
            "- existing_kind: if the item clearly belongs to one of the lab's existing equipment kinds, that kind's exact name; otherwise \"none\". Existing kinds: {$known}.",
            "- shape: the closest simple 3D shape, one key from: {$shapes}.",
            '- color: the main colour of the item as #RRGGBB.',
            '- category: one of '.implode(', ', self::CATEGORIES).'.',
            '- risk: the fire risk if this item is near a fire, one of '.implode(', ', self::RISKS).'. Flammable chemicals, compressed gas and heaters are High or Critical; fire safety equipment is Low.',
            '- reason: one short sentence on why you chose that risk.',
        ]);
    }

    /** @param list<string> $kinds */
    private function schema(array $kinds): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'object' => ['type' => 'string'],
                'existing_kind' => ['type' => 'string', 'enum' => array_values(array_unique([...$kinds, 'none']))],
                'shape' => ['type' => 'string', 'enum' => array_keys(AssetAppearanceService::SHAPES)],
                'color' => ['type' => 'string'],
                'category' => ['type' => 'string', 'enum' => self::CATEGORIES],
                'risk' => ['type' => 'string', 'enum' => self::RISKS],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['object', 'existing_kind', 'shape', 'color', 'category', 'risk', 'reason'],
            'additionalProperties' => false,
        ];
    }

    /** @param list<string> $kinds */
    private function askClaude(TelegramBotSetting $setting, string $bytes, string $mimeType, array $kinds): array
    {
        $client = new Client(apiKey: $setting->anthropic_api_key, requestOptions: array_filter([
            'timeout' => 40.0,
            'maxRetries' => 1,
            'transporter' => $this->transporter,
        ], fn ($value) => $value !== null));

        $message = $client->messages->create(
            model: $setting->claude_model ?: ClaudeChatModel::DEFAULT_MODEL,
            maxTokens: 4000,
            system: $this->instruction($kinds),
            messages: [[
                'role' => 'user',
                'content' => [
                    ImageBlockParam::with(source: Base64ImageSource::with(data: base64_encode($bytes), mediaType: $mimeType)),
                    ['type' => 'text', 'text' => 'Which item is this?'],
                ],
            ]],
            // A quick look is enough to classify one photo.
            outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => $this->schema($kinds)]],
        );

        if ($message->stopReason === 'refusal') {
            throw new \RuntimeException('Claude declined to look at the photo.');
        }
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $result = json_decode($block->text, true);

                return is_array($result) ? $result : [];
            }
        }

        return [];
    }

    /** @param list<string> $kinds */
    private function askGemini(TelegramBotSetting $setting, string $bytes, string $mimeType, array $kinds): array
    {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $this->instruction($kinds)."\nReturn JSON only."]]],
            'contents' => [[
                'role' => 'user',
                'parts' => [['inline_data' => ['mime_type' => $mimeType, 'data' => base64_encode($bytes)]]],
            ]],
            'generationConfig' => ['responseMimeType' => 'application/json'],
        ];
        $model = $setting->gemini_model ?: 'gemini-3.1-pro-preview';
        $response = Http::timeout(25)->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$setting->gemini_api_key}", $payload)->throw();
        $result = json_decode((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''), true);

        return is_array($result) ? $result : [];
    }

    /**
     * Never trusts the model's answer as is: every field is checked against the allowed values.
     *
     * @param  list<string>  $kinds
     */
    private function clean(array $result, array $kinds, string $provider): array
    {
        $shape = $result['shape'] ?? null;
        if (! is_string($shape) || ! isset(AssetAppearanceService::SHAPES[$shape])) {
            return ['error' => 'The photo did not match a known shape. Choose the kind and 3D shape yourself.'];
        }
        $existing = collect($kinds)->first(fn (string $kind): bool => strcasecmp($kind, trim((string) ($result['existing_kind'] ?? ''))) === 0);
        $fallback = app(AssetAppearanceService::class)->categoryForShape($shape);

        return [
            'object' => mb_substr(trim((string) ($result['object'] ?? '')), 0, 60) ?: ($existing ?? 'Item'),
            'shape' => $shape,
            'color' => app(AssetAppearanceService::class)->validColor($result['color'] ?? null) ?? AssetAppearanceService::SHAPE_COLORS[$shape],
            'category' => in_array($result['category'] ?? null, self::CATEGORIES, true) ? $result['category'] : $fallback['category'],
            'risk' => in_array($result['risk'] ?? null, self::RISKS, true) ? $result['risk'] : $fallback['risk'],
            'existing' => $existing,
            'reason' => mb_substr(trim((string) ($result['reason'] ?? '')), 0, 200),
            'provider' => $provider,
        ];
    }

    /** @return array{0: string, 1: string} */
    private function prepareImage(string $path, string $mimeType): array
    {
        $bytes = (string) file_get_contents($path);
        if (strlen($bytes) <= self::MAX_IMAGE_BYTES || ! function_exists('imagecreatefromstring')) {
            return [$bytes, $mimeType];
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return [$bytes, $mimeType];
        }
        $scaled = imagescale($image, min(1600, imagesx($image)));
        ob_start();
        imagejpeg($scaled ?: $image, null, 85);

        return [(string) ob_get_clean(), 'image/jpeg'];
    }
}
