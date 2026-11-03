<?php

namespace App\Http\Controllers;

use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\GeminiAssistantService;
use App\Services\TelegramActionConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class TelegramWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        TelegramBotSetting $setting,
        GeminiAssistantService $gemini,
        TelegramActionConfirmationService $confirmations,
    ): JsonResponse {
        abort_unless($setting->is_active, 404);
        $provided = (string) $request->header('X-Telegram-Bot-Api-Secret-Token');
        abort_unless($setting->webhook_secret && hash_equals($setting->webhook_secret, $provided), 401);
        $chatId = (string) $request->input('message.chat.id', '');
        $text = trim((string) $request->input('message.text', ''));
        if ($chatId === '' || $text === '') {
            return response()->json(['ok' => true]);
        }

        if (! $this->isKnownChat($setting, $chatId)) {
            // Anyone can find a bot, so only chats added in SafeLab hear about alerts.
            $reply = "This chat is not registered with SafeLab. Ask an administrator to add this chat ID: {$chatId}";
        } elseif (preg_match('/^CONFIRM\s+([A-Z0-9]{8})$/i', $text, $matches)) {
            $reply = $confirmations->confirm($setting, $chatId, $matches[1]);
        } elseif ($text === '/status') {
            $reply = implode("\n", [
                'SafeLab operational status',
                'Open alerts: '.AlertEvent::query()->whereIn('alert_status', ['New', 'Acknowledged'])->count(),
                'Online sensors: '.SensorNode::query()->where('health_status', 'Online')->count(),
                'Offline sensors: '.SensorNode::query()->where('health_status', 'Offline')->count(),
            ]);
        } else {
            try {
                $result = $gemini->interpret($text, $this->operationalContext());
                $reply = ($result['type'] ?? null) === 'action'
                    ? $confirmations->request($setting, $chatId, $result)
                    : (string) ($result['message'] ?? 'I could not safely answer that request.');
            } catch (\Throwable $exception) {
                report($exception);
                $reply = 'The AI assistant is temporarily unavailable. Use /status for current safety information.';
            }
        }
        Http::timeout(5)->post("https://api.telegram.org/bot{$setting->bot_token}/sendMessage", [
            'chat_id' => $chatId,
            'text' => $reply,
        ])->throw();

        return response()->json(['ok' => true]);
    }

    private function isKnownChat(TelegramBotSetting $setting, string $chatId): bool
    {
        return ($setting->default_chat_id && hash_equals((string) $setting->default_chat_id, $chatId))
            || NotificationRecipient::query()->where('telegram_chat_id', $chatId)->where('is_active', true)->exists();
    }

    /** @return array<string, mixed> */
    private function operationalContext(): array
    {
        return [
            'generated_at' => now()->toIso8601String(),
            'sensor_counts' => [
                'online' => SensorNode::query()->where('health_status', 'Online')->count(),
                'offline' => SensorNode::query()->where('health_status', 'Offline')->count(),
            ],
            'open_alerts' => AlertEvent::query()
                ->whereIn('alert_status', ['New', 'Acknowledged'])
                ->with('sensorNode:id,node_code,location')
                ->latest('triggered_at')
                ->limit(10)
                ->get(['id', 'node_id', 'alert_type', 'severity_level', 'alert_status', 'triggered_at'])
                ->map(fn (AlertEvent $alert) => [
                    'id' => $alert->id,
                    'type' => $alert->alert_type,
                    'severity' => $alert->severity_level,
                    'status' => $alert->alert_status,
                    'node' => $alert->sensorNode?->node_code,
                    'location' => $alert->sensorNode?->location,
                    'triggered_at' => $alert->triggered_at?->toIso8601String(),
                ])->all(),
        ];
    }
}
