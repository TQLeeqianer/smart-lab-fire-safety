<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Http;

class TelegramNotificationService
{
    public function send(AlertEvent $alert): NotificationLog
    {
        $chatId = config('services.telegram.chat_id');
        $token = config('services.telegram.bot_token');
        $log = $alert->notifications()->create([
            'telegram_chat_id' => $chatId,
            'message_status' => 'pending',
        ]);

        if (! $chatId || ! $token) {
            return $log;
        }

        try {
            $response = Http::post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $chatId,
                'text' => "Smart Lab Alert: {$alert->alert_type} ({$alert->severity_level})",
            ]);
            $log->update([
                'message_status' => $response->successful() ? 'sent' : 'failed',
                'sent_at' => now(),
            ]);
        } catch (\Throwable) {
            $log->update(['message_status' => 'failed']);
        }

        return $log;
    }
}
