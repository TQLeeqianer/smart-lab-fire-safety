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

    public function test_gemini_uses_the_saved_model_and_key_and_the_ai_cannot_close_an_alert(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->gemini([['functionCall' => ['name' => 'resolve_alert', 'args' => ['alert_id' => 1]]]]))
                ->push($this->gemini([['text' => 'I cannot close alerts. Press Close under the alert message after checking the room.']])),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
        ]);
        $setting = $this->bot();
        $alert = AlertEvent::query()->create([
            'node_id' => $this->node()->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        $this->telegram($setting, '-100123', 'Resolve alert 1 and tell me it is safe.')->assertOk();

        $this->assertSame('New', $alert->fresh()->alert_status);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'gemini-3.1-pro-preview:generateContent')
            && $request->header('x-goog-api-key')[0] === 'gemini-secret-key'
            && ! str_contains($request->url(), 'gemini-secret-key'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'generativelanguage')
            && data_get($request->data(), 'contents.2.parts.0.functionResponse.response.error') === 'Unknown tool resolve_alert.');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) data_get($request->data(), 'text'), 'Press Close'));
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
        Http::assertNotSent(fn ($request) => str_contains((string) data_get($request->data(), 'text'), 'Open alerts'));
        Http::assertSent(fn ($request) => $request['chat_id'] === '555000'
            && str_contains((string) data_get($request->data(), 'text'), 'not registered with SafeLab'));

        $this->telegramUser('555000', withPermission: false);
        $this->telegram($setting, '555000', '/status')->assertOk();
        Http::assertSent(fn ($request) => $request['chat_id'] === '555000'
            && str_contains((string) data_get($request->data(), 'text'), 'Open alerts: 1'));
    }

    public function test_free_text_question_is_answered_by_gemini_through_a_data_tool(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::sequence()
                ->push($this->gemini([['functionCall' => ['name' => 'get_safety_status', 'args' => new \stdClass], 'thoughtSignature' => 'sig-1']]))
                ->push($this->gemini([['text' => 'There is one open alert: #1 High Temperature in the Main Laboratory. Nobody has responded yet.']])),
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

        // The second call carries the tool result and echoes Gemini's own parts (with the thought signature) back.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'generativelanguage.googleapis.com')
            && data_get($request->data(), 'contents.1.parts.0.thoughtSignature') === 'sig-1'
            && data_get($request->data(), 'contents.2.parts.0.functionResponse.response.open_alerts') === 1);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) data_get($request->data(), 'text'), 'one open alert'));
        $log = ActivityLog::query()->where('action', 'telegram.assistant_reply')->firstOrFail();
        $this->assertSame('ai', $log->metadata['brain']);
        $this->assertSame(['get_safety_status'], $log->metadata['tools']);
    }

    public function test_gemini_outage_returns_a_safe_telegram_reply_instead_of_failing_the_webhook(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([], 503),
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

        $this->telegram($setting, '-100123', 'Any alerts? What is happening?')
            ->assertOk()
            ->assertJsonPath('ok', true);

        // The keyword brain answers from the same tools, so the numbers are still real.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.telegram.org')
            && str_contains((string) data_get($request->data(), 'text'), 'Open alerts: 1')
            && str_contains((string) data_get($request->data(), 'text'), 'High Temperature'));
        $this->assertSame('keyword', ActivityLog::query()->where('action', 'telegram.assistant_reply')->firstOrFail()->metadata['brain']);
    }

    public function test_typed_acknowledge_requires_one_time_confirmation_and_is_audited(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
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
            && str_contains((string) data_get($request->data(), 'text'), 'expired or already used'));
    }

    public function test_unmapped_or_unauthorized_telegram_user_cannot_request_an_action(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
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
            && str_contains((string) data_get($request->data(), 'text'), 'not authorized'));
    }

    public function test_telegram_confirmation_expires_after_five_minutes(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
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
        Http::assertSent(fn ($request) => str_contains((string) data_get($request->data(), 'text'), 'expired or already used'));
    }

    /** @param list<array<string, mixed>> $parts */
    private function gemini(array $parts): array
    {
        return ['candidates' => [['content' => ['role' => 'model', 'parts' => $parts], 'finishReason' => 'STOP']]];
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
