<?php

namespace App\Services\Assistant;

/**
 * One AI provider behind the assistant. The conversation is kept in a provider-neutral shape so another provider
 * (for example Claude) can be added as a second class without touching the assistant:
 *   ['role' => 'user', 'text' => '...']
 *   ['role' => 'model', 'text' => ?string, 'calls' => list<array{id: string, name: string, args: array}>, 'raw' => mixed]
 *   ['role' => 'tool', 'results' => list<array{id: string, name: string, result: array}>]
 */
interface ChatModel
{
    /** A short name for logs and the eval report, e.g. "gemini:gemini-3.1-pro-preview". */
    public function name(): string;

    /**
     * @param  list<array<string, mixed>>  $conversation
     * @param  list<array{name: string, description: string, parameters: array<string, mixed>}>  $tools
     * @return array{text: ?string, calls: list<array{id: string, name: string, args: array<string, mixed>}>, raw: mixed}
     *
     * @throws \Throwable when the provider cannot be reached or answers with an error
     */
    public function turn(string $system, array $conversation, array $tools): array;
}
