<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\TelegramNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverTelegramNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(public readonly int $notificationLogId) {}

    public function handle(TelegramNotificationService $telegram): void
    {
        $log = $telegram->deliver(NotificationLog::query()->findOrFail($this->notificationLogId));
        if ($log->message_status === 'failed') {
            throw new \RuntimeException($log->last_error ?: 'Telegram delivery failed.');
        }
    }
}
