<?php

namespace App\Services;

use App\Models\NotificationRecipient;
use App\Models\RollCallCheckIn;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\VoiceCall\BrigadeCaller;
use App\Services\VoiceCall\CallToken;
use Illuminate\Support\Collection;

/**
 * Tells everyone about a call for help: every phone with the app, the Telegram group, and the lab managers, who get
 * a SafeLab AI call that reads out who it is and where. A failure on one channel never stops the others.
 */
class EmergencyBroadcaster
{
    public function __construct(private readonly PushNotificationService $push, private readonly TelegramBotApi $telegram) {}

    /** @param 'new'|'escalated'|'updated'|'cancelled'|'safe' $kind */
    public function help(RollCallCheckIn $checkIn, string $kind): void
    {
        $checkIn->loadMissing(['user', 'area', 'rollCall.alert', 'rollCall.musterPoint.building']);
        $text = $this->message($checkIn, $kind);
        $room = $checkIn->area?->name ?? $checkIn->room ?? 'the building';

        rescue(fn () => $this->push->broadcast(
            match ($kind) {
                'cancelled' => 'Call for help taken back',
                'safe' => 'Safe now',
                'escalated' => 'NO REPLY: someone still needs help',
                default => 'SOMEONE NEEDS HELP',
            },
            $this->name($checkIn).' · '.$room.($checkIn->area?->floor ? ', floor '.$checkIn->area->floor : ''),
            ['type' => 'sos', 'kind' => $kind, 'check_in_id' => (string) $checkIn->id, 'roll_call_id' => (string) $checkIn->roll_call_id, 'route' => '/alarm'],
        ));

        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->bot_token) {
            return;
        }
        // A new or unanswered call for help rings the lab managers: SafeLab AI reads them who and where.
        $calling = in_array($kind, ['new', 'escalated'], true) && $checkIn->rollCall?->alert_event_id;
        $managers = $calling ? $this->managerChats() : collect();
        foreach ($this->groupChats($setting)->diff($managers) as $chatId) {
            rescue(fn () => $this->telegram->send($setting, $chatId, $text));
        }
        if ($calling) {
            $button = BrigadeCaller::canLink()
                ? ['inline_keyboard' => [[['text' => "\u{1F4DE} Answer SafeLab call", 'url' => CallToken::staff($checkIn->rollCall->alert_event_id, null)->url()]]]]
                : null;
            foreach ($managers as $chatId) {
                rescue(fn () => $this->telegram->send($setting, $chatId, "\u{1F4DE} SafeLab AI is calling you about a call for help.\n".$text, $button));
            }
        }
    }

    public function message(RollCallCheckIn $checkIn, string $kind): string
    {
        $practice = $checkIn->rollCall?->practice ? ' (PRACTICE)' : '';
        $where = ($checkIn->area?->name ?? $checkIn->room ?? 'an unknown room')
            .($checkIn->area?->floor ? ', floor '.$checkIn->area->floor : '')
            .($checkIn->rollCall?->musterPoint?->building ? ' ('.$checkIn->rollCall->musterPoint->building->name.')' : '');
        $gps = $checkIn->latitude !== null
            ? 'GPS: https://maps.google.com/?q='.$checkIn->latitude.','.$checkIn->longitude.($checkIn->accuracy_m ? ' (about '.$checkIn->accuracy_m.' m)' : '')
            : null;
        $answers = collect($checkIn->answers ?? [])->map(fn (bool $yes, string $key) => (EmergencyResponseService::QUESTIONS[$key] ?? $key).' '.($yes ? 'YES' : 'no'))->values()->implode(' · ');

        return implode("\n", array_filter(match ($kind) {
            'new' => [
                "\u{1F198} SOMEONE NEEDS HELP{$practice}",
                $this->name($checkIn).' pressed I need help at '.$checkIn->checked_in_at?->timezone(config('app.operational_timezone'))->format('H:i').'.',
                'Where: '.$where,
                $checkIn->user?->phone_number ? 'Phone: '.$checkIn->user->phone_number : null,
                $gps,
                'Lab managers and lecturers: go to help. Everyone else: do not go back in.',
            ],
            'escalated' => [
                "\u{26A0}\u{FE0F} NO REPLY{$practice}: ".$this->name($checkIn).' has not answered since asking for help.',
                'Where: '.$where,
                $gps,
                'Go to them now.',
            ],
            'updated' => [
                "\u{1F198} Update{$practice} from ".$this->name($checkIn).' ('.$where.')',
                $answers,
            ],
            'cancelled' => ["\u{2705} Taken back{$practice}: ".$this->name($checkIn).' says they pressed I need help by mistake or are fine now.'],
            'safe' => ["\u{2705} Safe now{$practice}: ".$this->name($checkIn).' is safe.'],
        }));
    }

    private function name(RollCallCheckIn $checkIn): string
    {
        return $checkIn->user?->full_name ?: $checkIn->name;
    }

    /** @return Collection<int, string> The group chat and every active Telegram recipient. */
    private function groupChats(TelegramBotSetting $setting): Collection
    {
        return collect([$setting->default_chat_id])
            ->concat(NotificationRecipient::query()->where('is_active', true)->pluck('telegram_chat_id'))
            ->filter()->map(fn ($chatId) => (string) $chatId)->unique()->values();
    }

    /** @return Collection<int, string> Telegram chats of the lab managers. */
    private function managerChats(): Collection
    {
        $managers = User::query()->where('user_status', 'Active')->with('role.permissions')->get()
            ->filter(fn (User $user) => $user->isSuperAdmin() || $user->hasPermission('claim.manage'))->pluck('id');

        return NotificationRecipient::query()->where('is_active', true)->whereIn('user_id', $managers)
            ->pluck('telegram_chat_id')->filter()->map(fn ($chatId) => (string) $chatId)->unique()->values();
    }
}
