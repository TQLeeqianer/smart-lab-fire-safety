<?php

namespace App\Services;

use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\Assistant\KeywordAssistant;
use Illuminate\Support\Facades\Log;

/** Sends an answer, then a picture of the readings it was built on, as BossBuddy does with its charts. */
final class TelegramReplySender
{
    public const MAX_PICTURES = 3;

    private const CAPTION = [
        'en' => '{room}: sensor readings for the hour up to {at}',
        'zh' => '{room}：到 {at} 为止一小时的传感器读数',
        'ms' => '{room}: bacaan sensor sejam sehingga {at}',
    ];

    public function __construct(private readonly TelegramBotApi $telegram, private readonly ReadingsPicture $picture) {}

    /** @param array{text: string, sensors: list<string>} $answer */
    public function send(TelegramBotSetting $setting, string $chatId, string $question, array $answer, string $before = ''): void
    {
        $this->telegram->send($setting, $chatId, $before.$answer['text']);
        if ($answer['sensors'] === []) {
            return;
        }
        $nodes = SensorNode::query()->with(['area', 'latestReading'])->whereIn('node_code', $answer['sensors'])->whereHas('latestReading')->orderBy('node_code')->limit(self::MAX_PICTURES)->get();
        foreach ($nodes as $node) {
            // The text is already sent, so a picture that fails is only logged.
            try {
                if (($png = $this->picture->draw($node)) !== null) {
                    $caption = strtr(self::CAPTION[KeywordAssistant::language($question)], [
                        '{room}' => $node->area?->name ?? $node->location ?? $node->node_code,
                        '{at}' => $node->latestReading->recorded_at->copy()->timezone(config('app.operational_timezone'))->format('H:i'),
                    ]);
                    $this->telegram->sendPhoto($setting, $chatId, $png, $caption);
                }
            } catch (\Throwable $exception) {
                // Only the type: the message of a failed request can hold the bot token.
                Log::warning('A readings picture could not be sent.', ['error' => $exception::class, 'code' => $exception->getCode()]);
            }
        }
    }
}
