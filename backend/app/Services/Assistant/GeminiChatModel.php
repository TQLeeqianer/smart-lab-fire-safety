<?php

namespace App\Services\Assistant;

use Illuminate\Support\Facades\Http;

/** Gemini function calling over REST, using the key and model saved in Telegram bot settings. */
final class GeminiChatModel implements ChatModel
{
    public function __construct(private readonly string $apiKey, private readonly string $model) {}

    public function name(): string
    {
        return 'gemini:'.$this->model;
    }

    public function turn(string $system, array $conversation, array $tools): array
    {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => array_map(fn (array $entry) => $this->content($entry), $conversation),
        ];
        if ($tools !== []) {
            $payload['tools'] = [['functionDeclarations' => array_map(fn (array $tool) => $this->declaration($tool), $tools)]];
            $payload['toolConfig'] = ['functionCallingConfig' => ['mode' => 'AUTO']];
        }
        $response = Http::timeout(25)
            ->withHeaders(['x-goog-api-key' => $this->apiKey])
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent", $payload)
            ->throw()
            ->json();

        $candidate = data_get($response, 'candidates.0');
        $parts = data_get($candidate, 'content.parts', []);
        if (! is_array($candidate) || ! is_array($parts) || $parts === []) {
            throw new \RuntimeException('Gemini returned no answer ('.(data_get($candidate, 'finishReason') ?? data_get($response, 'promptFeedback.blockReason') ?? 'empty').').');
        }
        $calls = [];
        $text = [];
        foreach ($parts as $i => $part) {
            if (isset($part['functionCall']['name'])) {
                $calls[] = ['id' => (string) ($part['functionCall']['id'] ?? 'call_'.$i), 'name' => (string) $part['functionCall']['name'], 'args' => (array) ($part['functionCall']['args'] ?? [])];
            } elseif (isset($part['text']) && ! ($part['thought'] ?? false)) {
                $text[] = $part['text'];
            }
        }

        // The raw parts go back unchanged on the next turn so Gemini keeps its thought signatures.
        return ['text' => $text === [] ? null : trim(implode('', $text)), 'calls' => $calls, 'raw' => $parts];
    }

    /** @return array<string, mixed> */
    private function content(array $entry): array
    {
        return match ($entry['role']) {
            'user' => ['role' => 'user', 'parts' => [['text' => (string) $entry['text']]]],
            'model' => ['role' => 'model', 'parts' => $entry['raw'] ?? [['text' => (string) ($entry['text'] ?? '')]]],
            'tool' => ['role' => 'user', 'parts' => array_map(fn (array $r) => ['functionResponse' => array_filter([
                'id' => str_starts_with($r['id'], 'call_') ? null : $r['id'],
                'name' => $r['name'],
                'response' => $r['result'],
            ], fn ($v) => $v !== null)], $entry['results'])],
        };
    }

    /** @return array<string, mixed> */
    private function declaration(array $tool): array
    {
        $declaration = ['name' => $tool['name'], 'description' => $tool['description']];
        $properties = $tool['parameters']['properties'] ?? [];
        if ((array) $properties !== []) {
            $declaration['parameters'] = $tool['parameters'];
        }

        return $declaration;
    }
}
