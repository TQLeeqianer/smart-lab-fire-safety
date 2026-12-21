<?php

namespace Tests\Feature;

use App\Models\TelegramBotSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** start-safelab.bat: the tunnel's new address becomes APP_URL and the Telegram webhook. */
class ConnectTelegramTunnelTest extends TestCase
{
    use RefreshDatabase;

    private string $env;

    private string $backup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->env = base_path('.env');
        $this->backup = File::exists($this->env) ? File::get($this->env) : '';
    }

    protected function tearDown(): void
    {
        File::put($this->env, $this->backup);
        parent::tearDown();
    }

    public function test_the_tunnel_address_from_the_log_is_saved_and_the_webhook_registered(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $setting = TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token-123456', 'webhook_secret' => 'secret', 'default_chat_id' => '-1', 'is_active' => true]);
        $log = tempnam(sys_get_temp_dir(), 'cf');
        file_put_contents($log, "INF Requesting new quick Tunnel\nINF |  https://old-name.trycloudflare.com |\nINF |  https://new-name-here.trycloudflare.com |\n");

        $this->artisan('telegram:connect-tunnel', ['--log' => $log, '--wait' => 1])->assertSuccessful();

        $this->assertStringContainsString('APP_URL=https://new-name-here.trycloudflare.com', File::get($this->env));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/setWebhook')
            && $request['url'] === "https://new-name-here.trycloudflare.com/api/telegram/webhook/{$setting->id}"
            && $request['secret_token'] === 'secret');
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.telegram_webhook_registered']);
    }

    public function test_without_a_tunnel_address_nothing_changes(): void
    {
        Http::fake();

        $this->artisan('telegram:connect-tunnel', ['--log' => 'missing.log', '--wait' => 1])->assertFailed();

        $this->assertSame($this->backup, File::get($this->env));
        Http::assertNothingSent();
    }
}
