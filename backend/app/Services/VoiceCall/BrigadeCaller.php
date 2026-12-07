<?php

namespace App\Services\VoiceCall;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\Building;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TelegramBotApi;
use Illuminate\Support\Carbon;

/**
 * "Call Bomba": SafeLab rings the fire brigade contact set in Settings through Telegram. When they answer, the AI
 * reports the fire itself (CallScript::brigade) and then answers their questions. The contact is whoever the
 * university sets: a fire station's Telegram, or for a demonstration a person playing the fire brigade. SafeLab never
 * dials 999 by itself; a person presses the button.
 */
class BrigadeCaller
{
    public function __construct(private readonly TelegramBotApi $telegram, private readonly ActivityLogger $activity) {}

    /** Who the button rings, or null when no contact is set. */
    public static function contact(): ?TelegramBotSetting
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();

        return $setting && $setting->bot_token && $setting->brigade_chat_id ? $setting : null;
    }

    /** Telegram only opens buttons that point at a public https address. */
    public static function canLink(): bool
    {
        $url = (string) config('app.url');
        $host = (string) parse_url($url, PHP_URL_HOST);

        return str_starts_with($url, 'https://') && ! in_array($host, ['localhost', '127.0.0.1', '::1'], true) && ! str_ends_with($host, '.test');
    }

    /** @return array{ok: bool, message: string, url: string} */
    public function call(AlertEvent $alert, User $by): array
    {
        $url = CallToken::brigade($alert->id)->url();
        $setting = self::contact();
        if (! $setting) {
            return ['ok' => false, 'message' => 'Set the fire brigade contact in Settings first.', 'url' => $url];
        }
        if (! self::canLink()) {
            return ['ok' => false, 'message' => 'Telegram needs a public https address for the call. Start the tunnel and set APP_URL.', 'url' => $url];
        }
        $alert->loadMissing('sensorNode.area');
        $room = $alert->sensorNode?->area;
        $building = $room?->building_id ? Building::query()->find($room->building_id) : null;
        $practice = $alert->source === 'simulation';
        $text = implode("\n", array_filter([
            "\u{1F692} SafeLab Sentinel: automatic fire report".($practice ? ' (PRACTICE)' : ''),
            'Fire alarm at '.($room?->name ?? 'a lab').($building ? ', '.$building->name : '').'.',
            'Tap Answer to hear the report from SafeLab AI and ask it questions by voice.',
        ]));
        // A button that opens inside Telegram (web_app) works only in a private chat; a group gets a normal link.
        $button = (int) $setting->brigade_chat_id > 0
            ? ['text' => "\u{1F4DE} Answer SafeLab call", 'web_app' => ['url' => $url]]
            : ['text' => "\u{1F4DE} Answer SafeLab call", 'url' => $url];

        try {
            $this->telegram->send($setting, (string) $setting->brigade_chat_id, $text, ['inline_keyboard' => [[$button]]]);
        } catch (\Throwable $exception) {
            report($exception);

            return ['ok' => false, 'message' => 'Telegram did not take the call. Check that the fire brigade contact has started the bot.', 'url' => $url];
        }
        $this->activity->record('alert.brigade_called', $alert, ['to' => $setting->brigade_name ?: 'fire brigade contact'], $by);

        return ['ok' => true, 'message' => 'Calling '.($setting->brigade_name ?: 'the fire brigade contact').'. When they answer, SafeLab AI reports the fire.', 'url' => $url];
    }

    /** When the fire brigade was last called about this alert, for the alert page. */
    public static function lastCall(AlertEvent $alert): ?Carbon
    {
        $at = ActivityLog::query()->where('action', 'alert.brigade_called')
            ->where('subject_type', $alert->getMorphClass())->where('subject_id', $alert->id)
            ->latest('id')->value('created_at');

        return $at ? Carbon::parse($at) : null;
    }
}
