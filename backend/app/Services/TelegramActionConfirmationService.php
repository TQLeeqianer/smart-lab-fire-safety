<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class TelegramActionConfirmationService
{
    public function __construct(
        private readonly AlertLifecycleService $alertLifecycle,
        private readonly ActivityLogger $activityLogger,
    ) {}

    /** @param array<string, mixed> $result */
    public function request(TelegramBotSetting $setting, string $chatId, array $result): string
    {
        $user = $this->userForChat($chatId);
        if (! $user || ! $user->hasPermission('alert.acknowledge')) {
            $this->activityLogger->record('telegram.action_denied', $setting, [
                'action' => $result['action'] ?? null,
                'chat_hash' => hash('sha256', $chatId),
                'reason' => 'missing_user_or_permission',
            ], $user);

            return 'This Telegram account is not authorized to perform that action.';
        }

        if (($result['action'] ?? null) !== 'acknowledge_alert') {
            return 'That action is not on the SafeLab allowlist.';
        }

        $alertId = filter_var(data_get($result, 'parameters.alert_id'), FILTER_VALIDATE_INT);
        $alert = $alertId ? AlertEvent::query()->find($alertId) : null;
        if (! $alert || $alert->alert_status !== 'New') {
            return 'The requested alert is unavailable or no longer awaiting acknowledgement.';
        }

        $token = Str::upper(Str::random(8));
        Cache::put($this->cacheKey($token), [
            'setting_id' => $setting->id,
            'chat_id' => $chatId,
            'user_id' => $user->id,
            'action' => 'acknowledge_alert',
            'alert_id' => $alert->id,
            'remarks' => data_get($result, 'parameters.remarks'),
        ], now()->addMinutes(5));
        $this->activityLogger->record('telegram.action_confirmation_requested', $alert, [
            'action' => 'acknowledge_alert',
            'expires_in_minutes' => 5,
        ], $user);

        return "Confirmation required. Reply CONFIRM {$token} within 5 minutes to acknowledge alert #{$alert->id}.";
    }

    public function confirm(TelegramBotSetting $setting, string $chatId, string $token): string
    {
        $key = $this->cacheKey($token);
        $pending = Cache::get($key);
        if (! is_array($pending)
            || (int) ($pending['setting_id'] ?? 0) !== $setting->id
            || ! hash_equals((string) ($pending['chat_id'] ?? ''), $chatId)) {
            return 'That confirmation code is expired or already used.';
        }

        $user = User::query()->with('role')->find($pending['user_id'] ?? null);
        if (! $user || $user->user_status !== 'Active' || ! $user->hasPermission('alert.acknowledge')) {
            Cache::forget($key);

            return 'This Telegram account is not authorized to perform that action.';
        }

        Cache::forget($key);
        $alert = AlertEvent::query()->find($pending['alert_id'] ?? null);
        if (! $alert || $alert->alert_status !== 'New') {
            return 'The requested alert is unavailable or no longer awaiting acknowledgement.';
        }

        $this->alertLifecycle->acknowledge($alert, $user, $pending['remarks'] ?? 'Acknowledged through Telegram AI assistant.');
        $this->activityLogger->record('telegram.action_confirmed', $alert, [
            'action' => 'acknowledge_alert',
        ], $user);

        return "Alert #{$alert->id} has been acknowledged. SafeLab has recorded your identity and timestamp.";
    }

    private function userForChat(string $chatId): ?User
    {
        return NotificationRecipient::query()
            ->where('telegram_chat_id', $chatId)
            ->where('is_active', true)
            ->with('user.role')
            ->first()
            ?->user;
    }

    private function cacheKey(string $token): string
    {
        return 'telegram-action-confirmation:'.hash('sha256', Str::upper($token));
    }
}
