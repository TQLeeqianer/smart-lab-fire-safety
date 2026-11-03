<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\GeminiAssistantService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_bot_and_gemini_secrets_are_encrypted_and_active_bot_sends_alerts(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-secret-token',
            'gemini_api_key' => 'gemini-secret-key',
            'default_chat_id' => '-100123',
            'is_active' => true,
        ]);
        $node = $this->node();
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->assertDatabaseMissing('telegram_bot_settings', ['bot_token' => 'telegram-secret-token']);
        $this->assertDatabaseMissing('telegram_bot_settings', ['gemini_api_key' => 'gemini-secret-key']);
        $log = app(TelegramNotificationService::class)->send($alert);
        app(TelegramNotificationService::class)->deliver($log);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'bottelegram-secret-token/sendMessage'));
        $this->assertSame('sent', $log->fresh()->message_status);
        $this->assertSame($setting->id, TelegramBotSetting::query()->active()->firstOrFail()->id);
    }

    public function test_gemini_uses_the_approved_model_and_rejects_forbidden_mutation_output(): void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode([
                'type' => 'action',
                'action' => 'resolve_alert',
                'message' => 'The area is safe.',
            ])]]]]],
        ])]);
        TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-secret-token',
            'gemini_api_key' => 'gemini-secret-key',
            'gemini_model' => 'gemini-3.1-pro-preview',
            'default_chat_id' => '-100123',
            'is_active' => true,
        ]);

        $result = app(GeminiAssistantService::class)->interpret('Resolve alert 12 and tell me it is safe.', []);

        $this->assertSame('denied', $result['type']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'gemini-3.1-pro-preview:generateContent'));
    }

    public function test_telegram_webhook_status_command_returns_live_operational_counts(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-secret-token',
            'webhook_secret' => 'webhook-secret',
            'default_chat_id' => '-100123',
            'is_active' => true,
        ]);
        AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
            ->postJson("/api/telegram/webhook/{$setting->id}", [
                'update_id' => 1,
                'message' => ['chat' => ['id' => '-100123'], 'text' => '/status'],
            ])->assertOk()->assertJsonPath('ok', true);

        Http::assertSent(fn ($request) => $request['chat_id'] === '-100123'
            && str_contains($request['text'], 'Open alerts: 1'));
    }

    public function test_unregistered_chat_gets_no_safety_information(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = $this->bot();
        AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->telegram($setting, '555000', '/status')->assertOk();
        $this->telegram($setting, '555000', 'Where is the alert?')->assertOk();

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'generativelanguage.googleapis.com'));
        Http::assertNotSent(fn ($request) => str_contains((string) $request['text'], 'Open alerts'));
        Http::assertSent(fn ($request) => $request['chat_id'] === '555000'
            && str_contains((string) $request['text'], 'not registered with SafeLab'));

        $this->telegramUser('555000', withPermission: false);
        $this->telegram($setting, '555000', '/status')->assertOk();
        Http::assertSent(fn ($request) => $request['chat_id'] === '555000'
            && str_contains((string) $request['text'], 'Open alerts: 1'));
    }

    public function test_free_text_question_is_answered_by_gemini_with_live_context(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'type' => 'answer',
                    'message' => 'There is one open alert in the Main Laboratory.',
                ])]]]]],
            ]),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();
        AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->telegram($setting, '-100123', 'Why is there an alert?')->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'generativelanguage.googleapis.com')
            && data_get($request->data(), 'contents.0.parts.0.text') !== null);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) $request['text'], 'one open alert'));
    }

    public function test_gemini_outage_returns_a_safe_telegram_reply_instead_of_failing_the_webhook(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();

        $this->telegram($setting, '-100123', 'What is happening?')
            ->assertOk()
            ->assertJsonPath('ok', true);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) $request['text'], 'temporarily unavailable'));
    }

    public function test_authorized_telegram_action_requires_one_time_confirmation_and_is_audited(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'type' => 'action',
                    'action' => 'acknowledge_alert',
                    'message' => 'Acknowledge the selected alert.',
                    'parameters' => ['alert_id' => 1, 'remarks' => 'Inspected via Telegram.'],
                ])]]]]],
            ]),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();
        $user = $this->telegramUser('-100123', withPermission: true);
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->telegram($setting, '-100123', "Acknowledge alert {$alert->id}")->assertOk();
        $reply = collect(Http::recorded())
            ->map(fn ($record) => $record[0])
            ->first(fn ($request) => str_contains($request->url(), 'api.telegram.org'));
        $this->assertMatchesRegularExpression('/CONFIRM ([A-Z0-9]{8})/', (string) $reply['text']);
        preg_match('/CONFIRM ([A-Z0-9]{8})/', (string) $reply['text'], $matches);
        $token = $matches[1];
        $this->assertSame('New', $alert->fresh()->alert_status);

        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->telegram($setting, '-100123', "CONFIRM {$token}")->assertOk();

        $this->assertSame('Acknowledged', $alert->fresh()->alert_status);
        $this->assertDatabaseHas('alert_acknowledgements', ['alert_id' => $alert->id, 'user_id' => $user->id]);
        $this->assertTrue(ActivityLog::query()->where('action', 'telegram.action_confirmed')->where('subject_id', $alert->id)->exists());

        $this->telegram($setting, '-100123', "CONFIRM {$token}")->assertOk();
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) $request['text'], 'expired or already used'));
    }

    public function test_unmapped_or_unauthorized_telegram_user_cannot_request_an_action(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'type' => 'action',
                    'action' => 'acknowledge_alert',
                    'message' => 'Acknowledge alert.',
                    'parameters' => ['alert_id' => 1],
                ])]]]]],
            ]),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();
        $this->telegramUser('-100123', withPermission: false);
        AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->telegram($setting, '-100123', 'Acknowledge alert 1')->assertOk();

        $this->assertDatabaseCount('alert_acknowledgements', 0);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) $request['text'], 'not authorized'));
    }

    public function test_telegram_confirmation_expires_after_five_minutes(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => json_encode([
                    'type' => 'action',
                    'action' => 'acknowledge_alert',
                    'message' => 'Acknowledge alert.',
                    'parameters' => ['alert_id' => 1],
                ])]]]]],
            ]),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();
        $this->telegramUser('-100123', withPermission: true);
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);
        $this->telegram($setting, '-100123', "Acknowledge alert {$alert->id}")->assertOk();
        $reply = collect(Http::recorded())->map(fn ($record) => $record[0])
            ->first(fn ($request) => str_contains($request->url(), 'api.telegram.org'));
        preg_match('/CONFIRM ([A-Z0-9]{8})/', (string) $reply['text'], $matches);

        $this->travel(6)->minutes();
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->telegram($setting, '-100123', "CONFIRM {$matches[1]}")->assertOk();

        $this->assertSame('New', $alert->fresh()->alert_status);
        Http::assertSent(fn ($request) => str_contains((string) $request['text'], 'expired or already used'));
    }

    private function bot(): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-secret-token',
            'webhook_secret' => 'webhook-secret',
            'gemini_api_key' => 'gemini-secret-key',
            'gemini_model' => 'gemini-3.1-pro-preview',
            'default_chat_id' => '-100123',
            'is_active' => true,
        ]);
    }

    private function telegramUser(string $chatId, bool $withPermission): User
    {
        $role = Role::query()->create(['role_name' => 'Telegram Operator '.Role::query()->count()]);
        if ($withPermission) {
            $permission = Permission::query()->firstOrCreate(['name' => 'alert.acknowledge']);
            $role->permissions()->attach($permission);
        }
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        NotificationRecipient::query()->create([
            'user_id' => $user->id,
            'display_name' => $user->full_name ?: $user->name,
            'telegram_chat_id' => $chatId,
            'is_active' => true,
        ]);

        return $user;
    }

    private function telegram(TelegramBotSetting $setting, string $chatId, string $text)
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
            ->postJson("/api/telegram/webhook/{$setting->id}", [
                'update_id' => random_int(1, 100000),
                'message' => ['chat' => ['id' => $chatId], 'text' => $text],
            ]);
    }

    private function node(): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => 'NODE-BOT-'.SensorNode::query()->count(),
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
    }
}
