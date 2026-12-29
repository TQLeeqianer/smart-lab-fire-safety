<?php

namespace Tests\Feature;

use App\Console\Commands\PollTelegram;
use App\Models\AlertEvent;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The bot without a tunnel: this computer fetches messages and button presses from Telegram. */
class PollTelegramTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_responding_press_fetched_from_telegram_is_recorded_and_taken_off_the_queue(): void
    {
        $this->bot();
        $alert = $this->alert();
        $this->responder();
        Http::fake([
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [
                ['update_id' => 70, 'message' => ['chat' => ['id' => 555], 'from' => ['id' => 555], 'text' => '/status']],
                ['update_id' => 71, 'callback_query' => ['id' => 'cb1', 'from' => ['id' => 555], 'data' => "ack:{$alert->id}", 'message' => ['message_id' => 9, 'chat' => ['id' => 555]]]],
            ]])->push(['ok' => true, 'result' => []]),
            '*' => Http::response(['ok' => true]),
        ]);

        $this->artisan('telegram:poll', ['--once' => true])->assertSuccessful();

        $this->assertSame('Acknowledged', $alert->fresh()->alert_status);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage') && str_contains($request['text'], 'Open alerts: 1'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/getUpdates') && $request['offset'] === 72);
        $this->assertNotNull(Cache::get(PollTelegram::HEARTBEAT));
    }

    public function test_one_update_that_fails_does_not_stop_the_next(): void
    {
        $this->bot();
        $alert = $this->alert();
        $this->responder();
        Http::fake([
            '*/getUpdates' => Http::sequence()->push(['ok' => true, 'result' => [
                ['update_id' => 1, 'message' => ['chat' => ['id' => 555], 'text' => '/status']],
                ['update_id' => 2, 'callback_query' => ['id' => 'cb1', 'from' => ['id' => 555], 'data' => "ack:{$alert->id}", 'message' => ['message_id' => 9, 'chat' => ['id' => 555]]]],
            ]])->push(['ok' => true, 'result' => []]),
            '*/sendMessage' => Http::sequence()->push(['ok' => false], 500)->whenEmpty(Http::response(['ok' => true])),
            '*' => Http::response(['ok' => true]),
        ]);

        $this->artisan('telegram:poll', ['--once' => true])->assertSuccessful();

        $this->assertSame('Acknowledged', $alert->fresh()->alert_status);
    }

    public function test_a_webhook_still_registered_is_removed_without_dropping_waiting_messages(): void
    {
        $this->bot();
        Http::fake([
            '*/getUpdates' => Http::response(['ok' => false, 'error_code' => 409, 'description' => 'Conflict'], 409),
            '*' => Http::response(['ok' => true]),
        ]);

        $this->artisan('telegram:poll', ['--once' => true])->assertFailed();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/deleteWebhook') && $request['drop_pending_updates'] === false);
        $this->assertNull(Cache::get(PollTelegram::HEARTBEAT));
    }

    public function test_the_tunnel_address_can_be_saved_without_touching_telegram(): void
    {
        $this->bot();
        Http::fake();
        $env = base_path('.env');
        $before = File::exists($env) ? File::get($env) : null;
        try {
            $this->artisan('telegram:connect-tunnel', ['--url' => 'https://some-name.trycloudflare.com', '--address-only' => true])->assertSuccessful();
            $this->assertStringContainsString('APP_URL=https://some-name.trycloudflare.com', File::get($env));
        } finally {
            $before === null ? File::delete($env) : File::put($env, $before);
        }
        Http::assertNothingSent();
    }

    private function bot(): TelegramBotSetting
    {
        return TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token-123456', 'webhook_secret' => 'secret', 'default_chat_id' => '-1', 'is_active' => true]);
    }

    private function alert(): AlertEvent
    {
        $node = SensorNode::query()->create(['node_code' => 'NODE-P', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }

    private function responder(): void
    {
        $role = Role::query()->create(['role_name' => 'Lecturer']);
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.acknowledge']));
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        NotificationRecipient::query()->create(['user_id' => $user->id, 'display_name' => 'Lee', 'telegram_chat_id' => '555', 'is_active' => true]);
    }
}
