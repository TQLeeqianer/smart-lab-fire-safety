<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\TelegramActionConfirmationService;
use App\Services\TelegramAlertButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class TelegramVoiceMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_voice_message_is_written_down_and_answered(): void
    {
        $this->fake('Any alerts now?', -0.2);
        $this->alert();
        $this->voice($this->bot())->assertOk();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/file/bottelegram-secret-token/voice/file_1.oga'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/audio/transcriptions') && str_contains($request->body(), 'OggSfake'));
        $this->assertReplied('Any alerts now?');
        $this->assertReplied('High Smoke Level');
    }

    public function test_a_spoken_action_changes_nothing(): void
    {
        $this->fake('CONFIRM ABCD1234', -0.2);
        $alert = $this->alert();
        $this->mock(TelegramActionConfirmationService::class)->shouldNotReceive('confirm', 'request');
        $this->voice($this->bot())->assertOk();
        $this->assertSame('New', $alert->fresh()->alert_status);
        $this->assertReplied('CONFIRM ABCD1234');
    }

    public function test_unclear_long_and_keyless_voice_messages_still_get_a_reply(): void
    {
        $this->fake('uh', -1.5);
        $setting = $this->bot();
        $this->voice($setting)->assertOk();
        $this->assertReplied('did not catch that');
        $this->voice($setting, 61)->assertOk();
        $this->assertReplied('too long');
        $setting->update(['groq_api_key' => null]);
        $this->voice($setting)->assertOk();
        $this->assertReplied('cannot listen to voice messages yet');
    }

    public function test_a_failed_speech_service_gets_a_reply_and_an_ok_webhook(): void
    {
        Http::fake([
            'https://api.telegram.org/bot*/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'voice/file_1.oga']]),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
            'https://api.groq.com/*' => Http::response([], 500),
        ]);
        $this->voice($this->bot())->assertOk();
        $this->assertReplied('could not process that voice message');
    }

    public function test_an_unregistered_chat_is_not_transcribed(): void
    {
        $this->fake('Any alerts now?', -0.2);
        $this->voice($this->bot(), chat: '999')->assertOk();
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'groq'));
        $this->assertReplied('not registered');
    }

    public function test_a_closing_note_has_to_be_typed(): void
    {
        $this->fake('It was steam', -0.2);
        $setting = $this->bot();
        $key = new \ReflectionMethod(TelegramAlertButtons::class, 'noteKey');
        Cache::put($key->invoke(app(TelegramAlertButtons::class), $setting, '100123', '100123'), 7, 60);
        $this->voice($setting)->assertOk();
        $this->assertReplied('type the closing note');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'groq'));
    }

    private function fake(string $text, float $logprob): void
    {
        Http::fake([
            'https://api.telegram.org/bot*/getFile*' => Http::response(['ok' => true, 'result' => ['file_path' => 'voice/file_1.oga']]),
            'https://api.telegram.org/file/*' => Http::response('OggSfake'),
            'https://api.telegram.org/*' => Http::response(['ok' => true]),
            'https://api.groq.com/*' => Http::response(['text' => $text, 'segments' => [['text' => $text, 'avg_logprob' => $logprob, 'no_speech_prob' => 0.01]]]),
        ]);
    }

    private function alert(): AlertEvent
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-VOICE', 'location' => 'Main Laboratory', 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        return AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);
    }

    private function bot(): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create([
            'name' => 'Bot', 'bot_token' => 'telegram-secret-token', 'webhook_secret' => 'webhook-secret',
            'groq_api_key' => 'groq-secret-key', 'default_chat_id' => '100123', 'is_active' => true,
        ]);
    }

    private function voice(TelegramBotSetting $setting, int $seconds = 3, string $chat = '100123'): TestResponse
    {
        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')->postJson("/api/telegram/webhook/{$setting->id}", [
            'update_id' => 1,
            'message' => ['chat' => ['id' => $chat], 'from' => ['id' => $chat], 'voice' => ['file_id' => 'abc', 'duration' => $seconds, 'mime_type' => 'audio/ogg']],
        ]);
    }

    private function assertReplied(string $text): void
    {
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && str_contains((string) $request['text'], $text));
    }
}
