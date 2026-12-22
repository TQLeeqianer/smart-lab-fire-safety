<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Messages\ToolUseBlock;
use Psr\Http\Client\ClientInterface;

/** Claude through the official Anthropic PHP SDK (Messages API with client tools), using the key saved in Telegram bot settings. */
final class ClaudeChatModel implements ChatModel
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /** Live calls use the faster model so nobody waits on the line, as BossBuddy's /call does. Same tools and fact check. */
    public const CALL_MODEL = 'claude-haiku-5-5';

    /** @param ClientInterface|null $transporter only for tests */
    public function __construct(
        private readonly string $apiKey,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function name(): string
    {
        return 'claude:'.$this->model;
    }

    public function turn(string $system, array $conversation, array $tools): array
    {
        $client = new Client(apiKey: $this->apiKey, requestOptions: array_filter([
            'timeout' => 60.0,
            'maxRetries' => 1,
            'transporter' => $this->transporter,
        ], fn ($value) => $value !== null));

        $request = [
            'model' => $this->model,
            'maxTokens' => 8000,
            'system' => $system,
            'messages' => array_map(fn (array $entry) => $this->message($entry), $conversation),
            // Thinking is always on; medium effort keeps chat replies quick, and a live call uses low effort to answer at once.
            'outputConfig' => ['effort' => $this->model === self::CALL_MODEL ? 'low' : 'medium'],
        ];
        // A call without tools (the closing-note writer) leaves the field out.
        if ($tools !== []) {
            $request['tools'] = array_map(fn (array $tool) => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['parameters'],
            ], $tools);
        }
        $message = $client->messages->create(...$request);

        if ($message->stopReason === 'refusal') {
            throw new \RuntimeException('Claude declined to answer (refusal).');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new \RuntimeException('Claude ran out of output tokens.');
        }
        $calls = [];
        $text = [];
        foreach ($message->content as $block) {
            if ($block instanceof ToolUseBlock) {
                $calls[] = ['id' => $block->id, 'name' => $block->name, 'args' => (array) $block->input];
            } elseif ($block->type === 'text') {
                $text[] = $block->text;
            }
        }

        // The whole content (thinking blocks included) goes back unchanged on the next turn, as the API requires.
        return ['text' => $text === [] ? null : trim(implode("\n", $text)), 'calls' => $calls, 'raw' => $message->content];
    }

    /** @return array<string, mixed> */
    private function message(array $entry): array
    {
        return match ($entry['role']) {
            'user' => ['role' => 'user', 'content' => (string) $entry['text']],
            'model' => ['role' => 'assistant', 'content' => $entry['raw'] ?? (string) ($entry['text'] ?? '')],
            'tool' => ['role' => 'user', 'content' => array_map(fn (array $r) => [
                'type' => 'tool_result',
                'toolUseID' => $r['id'],
                'content' => json_encode($r['result'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'isError' => isset($r['result']['error']),
            ], $entry['results'])],
        };
    }
}
