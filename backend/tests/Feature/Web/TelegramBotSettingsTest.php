<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramBotSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_save_encrypted_bot_and_gemini_configuration(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());

        Livewire::test('admin.system-settings')
            ->set('telegramName', 'Ason Production')
            ->set('telegramDefaultChatId', '-1009988')
            ->set('telegramBotToken', 'telegram-new-secret')
            ->set('geminiApiKey', 'gemini-new-secret')
            ->call('saveTelegramSettings')
            ->assertHasNoErrors()
            ->assertDispatched('settings-saved');

        $setting = TelegramBotSetting::query()->active()->firstOrFail();
        $this->assertSame('gemini-3.1-pro-preview', $setting->gemini_model);
        $this->assertSame('telegram-new-secret', $setting->bot_token);
        $this->assertSame('gemini-new-secret', $setting->gemini_api_key);
        $this->assertNotSame('telegram-new-secret', $setting->getRawOriginal('bot_token'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.telegram_bot_updated']);
        $this->assertStringNotContainsString('telegram-new-secret', json_encode($this->getConnection()->table('activity_logs')->get()));
    }

    public function test_administrator_can_choose_claude_and_save_an_encrypted_anthropic_key(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());

        Livewire::test('admin.system-settings')
            ->set('telegramName', 'Ason')
            ->set('telegramDefaultChatId', '-1009988')
            ->set('telegramBotToken', 'telegram-new-secret')
            ->set('aiProvider', 'claude')
            ->set('anthropicApiKey', 'anthropic-new-secret')
            ->call('saveTelegramSettings')
            ->assertHasNoErrors()
            ->assertSet('anthropicApiKey', '')
            ->assertDontSee('anthropic-new-secret');

        $setting = TelegramBotSetting::query()->active()->firstOrFail();
        $this->assertSame('claude', $setting->ai_provider);
        $this->assertSame('claude-opus-5-5', $setting->claude_model);
        $this->assertSame('anthropic-new-secret', $setting->anthropic_api_key);
        $this->assertNotSame('anthropic-new-secret', $setting->getRawOriginal('anthropic_api_key'));
        $this->assertArrayNotHasKey('anthropic_api_key', $setting->toArray());
        $this->assertStringNotContainsString('anthropic-new-secret', json_encode($this->getConnection()->table('activity_logs')->get()));

        Livewire::test('admin.system-settings')->set('aiProvider', 'chatgpt')->call('saveTelegramSettings')->assertHasErrors('aiProvider');
    }

    public function test_blank_secret_fields_keep_existing_values_and_webhook_secret_can_rotate(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();
        $oldWebhookSecret = $setting->webhook_secret;

        Livewire::test('admin.system-settings')
            ->set('telegramName', 'Ason Updated')
            ->set('telegramDefaultChatId', '-100200')
            ->set('telegramBotToken', '')
            ->set('geminiApiKey', '')
            ->call('saveTelegramSettings')
            ->call('rotateTelegramWebhookSecret')
            ->assertHasNoErrors();

        $setting->refresh();
        $this->assertSame('telegram-existing', $setting->bot_token);
        $this->assertSame('gemini-existing', $setting->gemini_api_key);
        $this->assertNotSame($oldWebhookSecret, $setting->webhook_secret);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.telegram_webhook_secret_rotated']);
    }

    public function test_connection_check_uses_get_me_and_records_success_without_rendering_secrets(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();

        Livewire::test('admin.system-settings')
            ->assertDontSee('telegram-existing')
            ->assertDontSee('gemini-existing')
            ->call('testTelegramConnection')
            ->assertHasNoErrors()
            ->assertSet('telegramConnectionMessage', 'Connected to @ason_bot.');

        $this->assertNotNull($setting->fresh()->tested_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.telegram_connection_tested']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'bottelegram-existing/getMe'));
    }

    public function test_administrator_can_register_the_active_bot_webhook_for_a_public_https_url(): void
    {
        config(['app.url' => 'https://safelab.example.test']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => true])]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();

        Livewire::test('admin.system-settings')
            ->call('registerTelegramWebhook')
            ->assertHasNoErrors()
            ->assertSet('telegramConnectionMessage', 'Telegram AI webhook registered successfully.');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'bottelegram-existing/setWebhook')
            && $request['url'] === "https://safelab.example.test/api/telegram/webhook/{$setting->id}"
            && $request['secret_token'] === 'webhook-existing'
            && $request['allowed_updates'] === ['message', 'callback_query']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.telegram_webhook_registered']);
    }

    public function test_connection_failure_is_shown_in_the_page_instead_of_throwing_an_exception(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false], 401)]);
        $this->actingAs($this->administrator());
        $this->setting();

        Livewire::test('admin.system-settings')
            ->call('testTelegramConnection')
            ->assertHasErrors(['telegramConnection'])
            ->assertSet('telegramConnectionMessage', '');
    }

    public function test_saving_tests_the_bot_straight_away_and_says_what_to_do_next(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();

        Livewire::test('admin.system-settings')
            ->call('saveTelegramSettings')
            ->assertHasNoErrors()
            ->assertSet('telegramConnectionMessage', 'Settings saved. Connected to @ason_bot. If the public URL (APP_URL) has changed, press Register Webhook so the bot can receive messages.')
            ->assertDontSee('Run Test Connection');

        $this->assertNotNull($setting->fresh()->tested_at);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'bottelegram-existing/getMe'));
    }

    public function test_a_new_token_that_telegram_rejects_is_saved_but_shown_as_untested(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => false], 401)]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();
        $setting->update(['tested_at' => now()]);

        Livewire::test('admin.system-settings')
            ->set('telegramBotToken', 'telegram-wrong-token')
            ->call('saveTelegramSettings')
            ->assertHasErrors(['telegramConnection'])
            ->assertSet('telegramConnectionMessage', '');

        $setting->refresh();
        $this->assertSame('telegram-wrong-token', $setting->bot_token);
        $this->assertNull($setting->tested_at);
    }

    public function test_saving_an_old_page_does_not_undo_a_chat_id_changed_elsewhere(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'ason_bot']])]);
        $this->actingAs($this->administrator());
        $setting = $this->setting();
        $page = Livewire::test('admin.system-settings');
        $setting->update(['default_chat_id' => '880373015']);

        $page->call('saveTelegramSettings')->assertHasErrors(['telegramDefaultChatId']);
        $this->assertSame('880373015', $setting->fresh()->default_chat_id);

        $page->set('telegramDefaultChatId', '-100555')->call('saveTelegramSettings')->assertHasNoErrors();
        $this->assertSame('-100555', $setting->fresh()->default_chat_id);
    }

    private function setting(): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create([
            'name' => 'Ason',
            'bot_token' => 'telegram-existing',
            'webhook_secret' => 'webhook-existing',
            'gemini_api_key' => 'gemini-existing',
            'gemini_model' => 'gemini-3.1-pro-preview',
            'default_chat_id' => '-100100',
            'is_active' => true,
        ]);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]);
    }
}
