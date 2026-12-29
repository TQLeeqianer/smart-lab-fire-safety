<?php

namespace Tests\Feature;

use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\TelegramBotSetting;
use App\Services\ReadingsPicture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramReadingsPictureTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_question_about_readings_gets_the_text_and_a_picture(): void
    {
        $this->fake();
        $this->sensor();
        $this->ask('现在温度多少？')->assertOk();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && str_contains($r['text'], '28.5'));
        Http::assertSent(fn (Request $r) => $this->isPicture($r) && str_contains($r->body(), 'Chemistry Lab：到'));
    }

    public function test_asking_for_a_picture_works_without_ai(): void
    {
        $this->fake();
        $this->sensor();
        $this->ask('send me a chart')->assertOk();
        Http::assertSent(fn (Request $r) => $this->isPicture($r));
    }

    public function test_the_buttons_under_the_chat_send_the_picture_without_ai_and_the_status(): void
    {
        $this->fake();
        $this->sensor();
        $this->ask('/menu')->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && data_get($r->data(), 'reply_markup.keyboard.0.0.text') === "\u{1F4CA} Readings picture");

        TelegramBotSetting::query()->update(['gemini_api_key' => encrypt('key', false)]);
        $this->ask("\u{1F4CA} Readings picture")->assertOk();
        Http::assertSent(fn (Request $r) => $this->isPicture($r));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'generativelanguage'));

        $this->ask("\u{2705} Status")->assertOk();
        Http::assertSent(fn (Request $r) => str_contains((string) ($r['text'] ?? ''), 'SafeLab operational status'));
    }

    public function test_other_questions_and_silent_sensors_get_no_picture(): void
    {
        $this->fake();
        $this->sensor(readings: 0);
        $this->ask('who is on duty?')->assertOk();
        $this->ask('temperature?')->assertOk();
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/sendPhoto'));
    }

    public function test_a_failed_picture_does_not_lose_the_answer(): void
    {
        Http::fake(['https://api.telegram.org/*/sendPhoto' => Http::response([], 500), 'https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $this->sensor();
        $this->ask('temperature?')->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sendMessage') && str_contains($r['text'], '28.5'));
    }

    public function test_the_picture_is_a_png_and_ignores_simulated_readings(): void
    {
        $node = $this->sensor();
        $before = app(ReadingsPicture::class)->draw($node);
        $this->assertSame([1200, 1080, IMAGETYPE_PNG], array_slice(getimagesizefromstring($before), 0, 3));
        SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 90, 'humidity' => 20, 'smoke_level' => 900, 'flame_detected' => true, 'recorded_at' => now()->subMinutes(3), 'source' => 'simulation']);
        $this->assertSame($before, app(ReadingsPicture::class)->draw($node->fresh()));
    }

    private function isPicture(Request $request): bool
    {
        return str_ends_with($request->url(), '/sendPhoto') && str_contains($request->body(), "\x89PNG");
    }

    private function fake(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
    }

    private function sensor(int $readings = 5): SensorNode
    {
        $node = SensorNode::query()->create(['node_code' => 'NODE-PIC', 'location' => 'Chemistry Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'health_status' => 'Online']);
        for ($i = 0; $i < $readings; $i++) {
            SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 28.5, 'humidity' => 75, 'smoke_level' => 110, 'flame_detected' => false, 'recorded_at' => now()->subMinutes($i), 'source' => 'device']);
        }

        return $node;
    }

    private function ask(string $text)
    {
        $setting = TelegramBotSetting::query()->firstOrCreate(['name' => 'Bot'], ['bot_token' => 'telegram-secret-token', 'webhook_secret' => 'webhook-secret', 'default_chat_id' => '100123', 'is_active' => true]);

        return $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'webhook-secret')->postJson("/api/telegram/webhook/{$setting->id}", [
            'update_id' => 1, 'message' => ['chat' => ['id' => '100123'], 'from' => ['id' => '100123'], 'text' => $text],
        ]);
    }
}
