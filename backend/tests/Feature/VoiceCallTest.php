<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\Assistant\ClaudeChatModel;
use App\Services\Assistant\ReplyVerifier;
use App\Services\Assistant\SafetyAssistant;
use App\Services\TelegramAlertButtons;
use App\Services\TelegramBotApi;
use App\Services\VoiceCall\CallToken;
use App\Services\VoiceCall\GroqSpeech;
use App\Services\VoiceCall\VoiceCallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/** The AI call (BossBuddy's /call for SafeLab): signed links, the call turns, Call Bomba and the Telegram buttons. */
class VoiceCallTest extends TestCase
{
    use RefreshDatabase;

    // ---- the signed call link ----

    public function test_a_call_token_round_trips_and_rejects_tampering_and_expiry(): void
    {
        $token = CallToken::staff(12, 3)->sign();
        $read = CallToken::verify($token);
        $this->assertSame([CallToken::STAFF, 12, 3], [$read->mode, $read->alertId, $read->userId]);

        [$body, $signature] = explode('.', $token);
        $forged = rtrim(strtr(base64_encode(json_encode(['m' => 'brigade', 'a' => 12, 'u' => 3, 'e' => time() + 999])), '+/', '-_'), '=');
        $this->assertNull(CallToken::verify("{$forged}.{$signature}"));
        $this->assertNull(CallToken::verify($token, time() + CallToken::STAFF_HOURS * 3600 + 1));
        $this->assertNull(CallToken::verify('nonsense'));
        $this->assertNull(CallToken::verify(null));
        $this->assertSame(CallToken::BRIGADE, CallToken::verify(CallToken::brigade(5)->sign())->mode);
    }

    public function test_the_call_page_opens_with_a_valid_link_and_says_when_it_expired(): void
    {
        $alert = $this->alert();

        $this->get('/call?t='.CallToken::brigade($alert->id)->sign())->assertOk()
            ->assertSee('SafeLab fire report')->assertSee('Answer')->assertSee('Main Laboratory');
        $this->get('/call?t=broken')->assertOk()->assertSee('Call link expired');
    }

    // ---- the turns ----

    public function test_the_fire_brigade_hears_a_report_written_by_code_when_they_answer(): void
    {
        $alert = $this->alert();

        $response = $this->turn(CallToken::brigade($alert->id), ['start' => '1'])->assertOk();

        $reply = $response->json('reply');
        $this->assertStringContainsString('this is SafeLab Sentinel, the automatic fire alarm system', $reply);
        $this->assertStringContainsString('in the Main Laboratory', $reply);
        $this->assertStringContainsString('smoke 700', $reply);
        $this->assertStringContainsString('None of our staff has answered the alarm yet.', $reply);
        $this->assertNull($response->json('audio')); // no Groq key: the phone reads it
        $this->assertDatabaseCount('activity_logs', 0); // no AI involved
    }

    public function test_a_question_is_answered_by_the_safelab_assistant_and_logged_as_a_call(): void
    {
        $this->bot(['gemini_api_key' => null]);
        $alert = $this->alert();

        $response = $this->turn(CallToken::staff($alert->id, null), ['text' => 'Any alerts now?'])->assertOk();

        $this->assertStringContainsString('#1 High Smoke Level', $response->json('reply'));
        $this->assertStringContainsString('alert 1 High Smoke Level', $response->json('speak'));
        $this->assertStringNotContainsString("\n", $response->json('speak'));
        $log = ActivityLog::query()->where('action', 'call.assistant_reply')->firstOrFail();
        $this->assertSame('staff', $log->metadata['call_mode']);
        $this->assertSame($alert->id, $log->metadata['about_alert']);
    }

    public function test_the_ai_sees_the_earlier_turns_and_the_voice_call_rules(): void
    {
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'Nobody is signed in to that room.']]], 'finishReason' => 'STOP']]])]);
        $this->bot();
        $alert = $this->alert();

        $this->turn(CallToken::brigade($alert->id), [
            'text' => 'And who is inside?',
            'history' => json_encode([['role' => 'user', 'text' => 'Which floor is it?'], ['role' => 'assistant', 'text' => 'The ground floor.']]),
        ])->assertOk()->assertJsonPath('reply', 'Nobody is signed in to that room.');

        Http::assertSent(function ($request) use ($alert) {
            $data = $request->data();

            return data_get($data, 'contents.0.parts.0.text') === 'Which floor is it?'
                && data_get($data, 'contents.1.parts.0.text') === 'The ground floor.'
                && str_starts_with((string) data_get($data, 'contents.2.parts.0.text'), "Spoken on a live call, transcribed:\n\"\"\"And who is inside?\"\"\"")
                && str_contains((string) data_get($data, 'contents.2.parts.0.text'), 'one to three short spoken sentences')
                && str_contains((string) data_get($data, 'systemInstruction.parts.0.text'), 'Voice call (these override')
                && str_contains((string) data_get($data, 'systemInstruction.parts.0.text'), "answered SafeLab's automatic call about alert #{$alert->id}");
        });
    }

    public function test_a_full_date_before_a_word_is_not_read_as_a_day_and_month(): void
    {
        // Found in the first live call: "2026-12-06 16:58 marks ..." was read as the date "06 mar(ks)".
        $check = app(ReplyVerifier::class)->verify('The alarm at 2026-12-06 16:58 marks the start; on 6 Dec smoke was 700, not on 7 March.', ['started 2026-12-06 16:58, smoke 700']);

        $this->assertSame(['7 March'], $check['ungrounded']);
    }

    public function test_saying_bye_ends_the_call_without_asking_the_ai(): void
    {
        Http::fake();
        $this->bot();

        $this->turn(CallToken::staff(null, null), ['text' => 'ok thanks, bye'])->assertOk()->assertJsonPath('hangUp', true);
        $this->assertTrue(VoiceCallService::isGoodbye('挂电话'));
        $this->assertFalse(VoiceCallService::isGoodbye('Is anybody inside?'));
        Http::assertNothingSent();
    }

    public function test_speech_goes_through_groq_whisper_and_comes_back_as_a_natural_voice(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/audio/transcriptions' => Http::response(['text' => ' Any alerts now? ', 'segments' => [['text' => 'Any alerts now?', 'avg_logprob' => -0.2, 'no_speech_prob' => 0.01]]]),
            'https://api.groq.com/openai/v1/audio/speech' => Http::response('RIFFfake', 200, ['Content-Type' => 'audio/wav']),
        ]);
        $this->bot(['gemini_api_key' => null, 'groq_api_key' => 'groq-secret-key']);
        $this->alert();

        $response = $this->turn(CallToken::staff(null, null), ['audio' => UploadedFile::fake()->createWithContent('voice.webm', 'webm-bytes')])->assertOk();

        $response->assertJsonPath('heard', 'Any alerts now?');
        $this->assertStringContainsString('Open alerts: 1', $response->json('reply'));
        $this->assertSame(base64_encode('RIFFfake'), $response->json('audio.0'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/audio/speech') && data_get($request->data(), 'model') === GroqSpeech::TTS_MODEL);
    }

    public function test_unclear_speech_is_asked_again_and_audio_needs_a_groq_key(): void
    {
        $this->assertFalse(GroqSpeech::gate(['text' => 'uh', 'segments' => [['text' => 'uh', 'avg_logprob' => -1.5, 'no_speech_prob' => 0.9]]])['ok']);
        $this->assertTrue(GroqSpeech::gate(['text' => 'who is inside', 'segments' => [['text' => 'who is inside', 'avg_logprob' => -0.8, 'no_speech_prob' => 0.1]]])['unsure']);
        $this->assertSame(['One. Two.', 'Three.'], GroqSpeech::chunks('One. Two. Three.', 10));
        $this->bot();

        $this->turn(CallToken::staff(null, null), ['audio' => UploadedFile::fake()->createWithContent('voice.webm', 'x')])->assertStatus(503);
    }

    public function test_asking_for_another_language_switches_the_call_and_answers_follow_it(): void
    {
        $this->assertSame('zh', VoiceCallService::languageRequest('可以讲中文吗'));
        $this->assertSame('en', VoiceCallService::languageRequest('Can you speak English?'));
        $this->assertSame('ms', VoiceCallService::languageRequest('cakap Melayu boleh?'));
        $this->assertNull(VoiceCallService::languageRequest('Any fire in the Chinese medicine lab today?'));
        Http::fake(['https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => '现在没有未处理的警报。']]], 'finishReason' => 'STOP']]])]);
        $this->bot();

        // The switch is code only: no AI, the call says so in the new language and the page asks again.
        $this->turn(CallToken::staff(null, null), ['text' => '讲中文'])->assertOk()
            ->assertJsonPath('langSwitched', true)->assertJsonPath('lang', 'zh')->assertJsonPath('reply', '好的，我现在开始讲中文。');
        Http::assertNothingSent();

        $this->turn(CallToken::staff(null, null), ['text' => 'Any alerts now?', 'lang' => 'zh'])->assertOk();
        Http::assertSent(fn ($request) => str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'always reply in Simplified Chinese'));
        $this->turn(CallToken::staff(null, null), ['text' => '好的，拜拜'])->assertJsonPath('hangUp', true)->assertJsonPath('reply', '好的，SafeLab 先挂电话了，再见。');
    }

    public function test_a_live_call_uses_the_faster_claude_model_like_bossbuddy(): void
    {
        $setting = $this->bot(['ai_provider' => 'claude', 'anthropic_api_key' => 'anthropic-secret-key', 'claude_model' => 'claude-opus-5-5']);

        $this->assertSame('claude:claude-opus-5-5', SafetyAssistant::modelFor($setting)->name());
        $this->assertSame('claude:'.ClaudeChatModel::CALL_MODEL, SafetyAssistant::modelFor($setting, call: true)->name());
    }

    public function test_each_answer_on_a_call_opened_from_telegram_is_kept_in_that_chat(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['role' => 'model', 'parts' => [['text' => 'There are no open alerts.']]], 'finishReason' => 'STOP']]]),
            'https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9]]),
        ]);
        $this->bot();
        $token = CallToken::staff(null, null, null, '880373015');
        $this->assertSame('880373015', CallToken::verify($token->sign())->chatId);

        $this->turn($token, ['text' => 'Any alerts now?'])->assertOk()->assertJsonPath('reply', 'There are no open alerts.');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && $request['chat_id'] === '880373015'
            && $request['text'] === "\u{1F4DE} On the call you asked: \"Any alerts now?\"\n\nThere are no open alerts.");
    }

    public function test_an_expired_link_or_a_deleted_alert_ends_the_call(): void
    {
        $this->postJson('/api/call/turn', ['t' => 'forged.token', 'start' => '1'])->assertStatus(401);
        $this->turn(CallToken::brigade(999), ['start' => '1'])->assertStatus(404);
    }

    // ---- Call Bomba ----

    public function test_call_bomba_rings_the_brigade_contact_in_telegram_with_an_answer_button(): void
    {
        config(['app.url' => 'https://safelab.example.com']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->bot(['brigade_chat_id' => '555000111', 'brigade_name' => 'Bomba (demo)']);
        $alert = $this->alert();
        $user = $this->user(['alert.view', 'alert.acknowledge']);
        Sanctum::actingAs($user);

        $this->postJson("/api/alerts/{$alert->id}/brigade-call")->assertOk()
            ->assertJsonPath('ok', true)->assertJsonPath('message', 'Calling Bomba (demo). When they answer, SafeLab AI reports the fire.');

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
            && data_get($request->data(), 'chat_id') === '555000111'
            && str_contains((string) data_get($request->data(), 'text'), 'automatic fire report')
            && str_starts_with((string) data_get($request->data(), 'reply_markup.inline_keyboard.0.0.web_app.url'), 'https://safelab.example.com/call?t='));
        $log = ActivityLog::query()->where('action', 'alert.brigade_called')->firstOrFail();
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame('Bomba (demo)', $log->metadata['to']);
    }

    public function test_call_bomba_explains_what_is_missing_and_needs_permission(): void
    {
        Http::fake();
        $alert = $this->alert();
        Sanctum::actingAs($this->user(['alert.view', 'alert.acknowledge']));
        $this->postJson("/api/alerts/{$alert->id}/brigade-call")->assertStatus(422)->assertJsonPath('message', 'Set the fire brigade contact in Settings first.');

        $this->bot(['brigade_chat_id' => '555000111']);
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->postJson("/api/alerts/{$alert->id}/brigade-call")->assertStatus(422)->assertJsonPath('ok', false);
        Http::assertNothingSent();

        Sanctum::actingAs($this->user(['alert.view']));
        $this->postJson("/api/alerts/{$alert->id}/brigade-call")->assertForbidden();
        $this->getJson("/api/alerts/{$alert->id}/call-link")->assertOk()->assertJsonPath('brigade_contact', 'the fire brigade contact');
    }

    public function test_the_alert_page_offers_the_ai_call_and_shows_a_qr_code_when_telegram_cannot_ring(): void
    {
        Http::fake();
        $alert = $this->alert();
        $this->actingAs($this->user(['alert.view', 'alert.acknowledge']));

        Livewire::test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSee('Talk to SafeLab AI')->assertSee('Call Bomba (AI)')
            ->call('callBrigade', $alert->id)
            ->assertSee('Set the fire brigade contact in Settings first.')
            ->assertSee('Or scan to answer the fire brigade call on another phone.');
        Http::assertNothingSent();
    }

    public function test_settings_save_the_fire_brigade_contact_and_the_groq_key(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $setting = $this->bot();
        $this->actingAs($this->user(['settings.manage']));

        Livewire::test('admin.system-settings')
            ->set('telegramDefaultChatId', '-100123')
            ->set('brigadeChatId', 'not a number')
            ->call('saveTelegramSettings')->assertHasErrors('brigadeChatId')
            ->set('brigadeChatId', '555000111')->set('brigadeName', 'Bomba (demo)')->set('groqApiKey', 'gsk_test_key_123')
            ->call('saveTelegramSettings')->assertHasNoErrors();

        $setting->refresh();
        $this->assertSame(['555000111', 'Bomba (demo)', 'gsk_test_key_123'], [$setting->brigade_chat_id, $setting->brigade_name, $setting->groq_api_key]);
    }

    // ---- Telegram ----

    public function test_alert_messages_get_a_call_button_only_on_a_public_https_address(): void
    {
        $alert = $this->alert();
        config(['app.url' => 'http://127.0.0.1:8000']);
        $this->assertCount(1, TelegramAlertButtons::keyboardFor($alert)['inline_keyboard']);

        config(['app.url' => 'https://safelab.example.com']);
        $row = TelegramAlertButtons::keyboardFor($alert)['inline_keyboard'][1][0];
        $this->assertSame("\u{1F4DE} Call SafeLab AI", $row['text']);
        $this->assertSame($alert->id, CallToken::verify(substr($row['url'], strpos($row['url'], 't=') + 2))->alertId);
    }

    public function test_the_call_command_sends_a_button_that_opens_inside_telegram(): void
    {
        config(['app.url' => 'https://safelab.example.com']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = $this->bot(['default_chat_id' => '4242']);

        $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
            ->postJson("/api/telegram/webhook/{$setting->id}", ['update_id' => 1, 'message' => ['chat' => ['id' => '4242'], 'text' => '/call']])->assertOk();

        Http::assertSent(fn ($request) => str_contains((string) data_get($request->data(), 'reply_markup.inline_keyboard.0.0.web_app.url'), '/call?t='));
    }

    public function test_every_reply_to_a_safelab_chat_ends_with_the_call_button_like_bossbuddy(): void
    {
        config(['app.url' => 'https://safelab.example.com']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = $this->bot(['default_chat_id' => '4242', 'gemini_api_key' => null]);

        foreach (['4242' => 'web_app.url', '-100999' => null] as $chat => $path) {
            $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')
                ->postJson("/api/telegram/webhook/{$setting->id}", ['update_id' => random_int(1, 99999), 'message' => ['chat' => ['id' => $chat], 'text' => 'Any alerts now?']])->assertOk();
        }

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && data_get($request->data(), 'chat_id') === '4242'
            && str_contains((string) data_get($request->data(), 'reply_markup.inline_keyboard.0.0.web_app.url'), '/call?t='));
        // A chat SafeLab does not know is told its ID, with no call link (the link reads SafeLab data).
        Http::assertSent(fn ($request) => data_get($request->data(), 'chat_id') === '-100999' && data_get($request->data(), 'reply_markup') === null);
        $this->assertSame(['inline_keyboard' => [[['text' => 'x', 'web_app' => ['url' => 'u']]]]], TelegramBotApi::withCallButton($setting, '4242', ['inline_keyboard' => [[['text' => 'x', 'web_app' => ['url' => 'u']]]]]));
    }

    private function turn(CallToken $token, array $fields)
    {
        return $this->post('/api/call/turn', ['t' => $token->sign(), ...$fields], ['Accept' => 'application/json']);
    }

    private function bot(array $overrides = []): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-secret-token',
            'webhook_secret' => 'webhook-secret',
            'gemini_api_key' => 'gemini-secret-key',
            'gemini_model' => 'gemini-3.1-pro-preview',
            'ai_provider' => 'gemini',
            'default_chat_id' => '-100123',
            'is_active' => true,
            ...$overrides,
        ]);
    }

    /** @param list<string> $permissions */
    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Call Role '.Role::query()->count()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    private function alert(): AlertEvent
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-C-'.SensorNode::query()->count(),
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Smoke Level',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 450, 'flame_threshold' => true],
        ]);
        $reading = $node->readings()->create(['temperature' => 31, 'humidity' => 50, 'smoke_level' => 700, 'flame_detected' => false, 'recorded_at' => now()]);
        $alert->update(['sensor_reading_id' => $reading->id]);

        return $alert;
    }
}
