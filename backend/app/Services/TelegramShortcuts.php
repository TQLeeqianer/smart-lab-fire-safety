<?php

namespace App\Services;

/**
 * The buttons that stay under the Telegram chat, and the same shortcuts as commands, so nobody has to type during an
 * alarm. Pressing one sends its label; `question` is what SafeLab then answers. `direct` ones never wait for the AI.
 */
final class TelegramShortcuts
{
    private const KEYS = [
        'picture' => ['label' => "\u{1F4CA} Readings picture", 'question' => 'Send me the readings picture', 'direct' => true, 'about' => 'Latest readings with a chart'],
        'now' => ['label' => "\u{1F525} What is happening now?", 'question' => 'What is happening now?', 'direct' => false, 'about' => 'What is happening now?'],
        'room' => ['label' => "\u{1F4CD} Which room, how serious?", 'question' => 'Which room has the alert, and how serious is it?', 'direct' => false, 'about' => 'Which room has the alert'],
        'status' => ['label' => "\u{2705} Status", 'question' => '/status', 'direct' => true, 'about' => 'Open alerts and sensors'],
    ];

    /** @return array{question: string, direct: bool}|null */
    public static function match(string $text): ?array
    {
        $text = trim((string) preg_replace('/^(\/\w+)@\w+$/', '$1', trim($text)));
        foreach (self::KEYS as $command => $key) {
            if ($text === $key['label'] || strtolower($text) === '/'.$command) {
                return ['question' => $key['question'], 'direct' => $key['direct']];
            }
        }

        return null;
    }

    /** @return array<string, mixed> Telegram reply_markup */
    public static function keyboard(): array
    {
        return [
            'keyboard' => array_chunk(array_map(fn (array $key) => ['text' => $key['label']], array_values(self::KEYS)), 2),
            'resize_keyboard' => true,
            'is_persistent' => true,
        ];
    }

    /** @return list<array{command: string, description: string}> for Telegram's own Menu button */
    public static function commands(): array
    {
        return [
            ...array_map(fn (string $command, array $key) => ['command' => $command, 'description' => $key['about']], array_keys(self::KEYS), self::KEYS),
            ['command' => 'call', 'description' => 'Talk to SafeLab AI'],
            ['command' => 'menu', 'description' => 'Show the buttons'],
        ];
    }
}
