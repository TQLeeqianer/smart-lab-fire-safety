<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\PushDevice;
use Illuminate\Support\Facades\Http;

class PushNotificationService
{
    public function __construct(private readonly FcmAccessTokenProvider $tokens) {}

    public function send(AlertEvent $alert): int
    {
        $projectId = config('services.firebase.project_id');
        if (! is_string($projectId) || $projectId === '') {
            return 0;
        }

        $alert->loadMissing('sensorNode');
        $accessToken = $this->tokens->token();
        $delivered = 0;
        PushDevice::query()
            ->with('user.role.permissions')
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('user_status', 'Active'))
            ->each(function (PushDevice $device) use ($alert, $projectId, $accessToken, &$delivered): void {
                // A student is told to leave for a fire, not about an offline sensor or an early warning.
                if (! in_array($alert->alert_type, RollCallService::EVACUATION_TYPES, true) && ! $device->user->hasPermission('alert.view')) {
                    return;
                }
                $response = Http::withToken($accessToken)
                    ->acceptJson()
                    ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                        'message' => [
                            'token' => $device->device_token,
                            'notification' => [
                                'title' => $alert->severity_level.' FIRE SAFETY ALERT',
                                'body' => ($alert->sensorNode?->location ?? 'Unknown location').' - '.$alert->alert_type,
                            ],
                            'data' => [
                                'type' => 'fire_alert',
                                'alert_id' => (string) $alert->id,
                                'severity' => (string) $alert->severity_level,
                                'route' => '/alerts/'.$alert->id,
                            ],
                            'android' => [
                                'priority' => 'high',
                                'notification' => ['channel_id' => 'fire_alerts', 'sound' => 'fire_alarm'],
                            ],
                            'apns' => [
                                'headers' => ['apns-priority' => '10'],
                                'payload' => ['aps' => [
                                    'sound' => 'fire_alarm.aiff',
                                    'interruption-level' => 'time-sensitive',
                                    'content-available' => 1,
                                ]],
                            ],
                        ],
                    ]);

                if ($response->successful()) {
                    $alert->receipts()->updateOrCreate(
                        ['user_id' => $device->user_id, 'channel' => 'push'],
                        ['delivered_at' => now()],
                    );
                    $delivered++;
                } elseif (in_array($response->status(), [400, 404], true)) {
                    $device->update(['is_active' => false]);
                }
            });

        return $delivered;
    }

    /**
     * A message to every phone with the app, whoever it belongs to: a call for help reaches every person in the
     * building, not only staff on duty. Android shows it as a full-screen alarm that keeps ringing.
     *
     * @param  array<string, string>  $data
     */
    public function broadcast(string $title, string $body, array $data): int
    {
        $projectId = config('services.firebase.project_id');
        if (! is_string($projectId) || $projectId === '') {
            return 0;
        }
        $accessToken = $this->tokens->token();
        $delivered = 0;
        PushDevice::query()->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('user_status', 'Active'))
            ->each(function (PushDevice $device) use ($projectId, $accessToken, $title, $body, $data, &$delivered): void {
                $response = Http::withToken($accessToken)->acceptJson()
                    ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", ['message' => [
                        'token' => $device->device_token,
                        'notification' => ['title' => $title, 'body' => $body],
                        'data' => $data,
                        'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'fire_alerts', 'sound' => 'fire_alarm']],
                        'apns' => ['headers' => ['apns-priority' => '10'], 'payload' => ['aps' => ['sound' => 'fire_alarm.aiff', 'interruption-level' => 'time-sensitive']]],
                    ]]);
                if ($response->successful()) {
                    $delivered++;
                } elseif (in_array($response->status(), [400, 404], true)) {
                    $device->update(['is_active' => false]);
                }
            });

        return $delivered;
    }
}
