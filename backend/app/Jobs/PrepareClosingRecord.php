<?php

namespace App\Jobs;

use App\Models\AlertEvent;
use App\Models\TelegramBotSetting;
use App\Services\ActivityLogger;
use App\Services\Assistant\ClosingNoteWriter;
use App\Services\Assistant\SafetyAssistant;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramBotApi;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * After someone writes a closing note in Telegram: asks the AI to turn it into a record, then shows the confirm card.
 * Without an AI model, or if the record fails the check, the card shows the person's own words, as before.
 */
class PrepareClosingRecord implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(
        public readonly int $settingId,
        public readonly string $chatId,
        public readonly string $fromId,
        public readonly int $alertId,
        public readonly string $note,
    ) {}

    public function handle(ClosingNoteWriter $writer, TelegramAlertButtons $buttons, TelegramBotApi $telegram, ActivityLogger $activity): void
    {
        $setting = TelegramBotSetting::query()->active()->find($this->settingId);
        if (! $setting) {
            return;
        }
        $alert = AlertEvent::query()->find($this->alertId);
        $model = SafetyAssistant::modelFor($setting);
        $result = ['record' => null];
        if ($alert && $model) {
            $telegram->typing($setting, $this->chatId);
            $result = $writer->write($this->note, $alert, $model);
            $activity->record('telegram.closing_record', $alert, [
                'chat_hash' => hash('sha256', $this->chatId),
                'brain' => $result['brain'],
                'model' => $result['model'],
                'ungrounded' => $result['ungrounded'],
                'error' => $result['error'],
            ], TelegramAlertButtons::userFor($this->fromId));
        }
        $buttons->offerClose($setting, $this->chatId, $this->fromId, $this->alertId, $this->note, $result['record']);
    }
}
