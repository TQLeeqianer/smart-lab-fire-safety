<?php

namespace App\Console\Commands;

use App\Models\TelegramBotSetting;
use App\Services\ActivityLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Run by start-safelab.bat after it opens a Cloudflare quick tunnel: the tunnel gets a new https address every time,
 * so this saves it as APP_URL (call links, Telegram buttons) and points the Telegram bot's webhook at it, the same
 * as pressing Register Webhook in Settings. Then the web app and the AI bot come up together.
 */
class ConnectTelegramTunnel extends Command
{
    private const TRIES = 24;

    protected $signature = 'telegram:connect-tunnel {--log= : cloudflared log file to read the tunnel address from} {--url= : the tunnel address, instead of --log} {--wait=60 : seconds to wait for the address} {--address-only : save the address and leave Telegram alone, for when telegram:poll runs}';

    protected $description = 'Save the Cloudflare tunnel address as APP_URL and register the Telegram webhook on it';

    public function handle(ActivityLogger $activity): int
    {
        $url = $this->option('url') ?: $this->fromLog((string) $this->option('log'), (int) $this->option('wait'));
        if (! $url || ! preg_match('#^https://[a-z0-9.-]+$#i', $url)) {
            $this->error('No tunnel address found. Is cloudflared running?');

            return self::FAILURE;
        }
        $this->saveAppUrl($url);
        config(['app.url' => $url]);
        $this->info("APP_URL is now {$url}");
        if ($this->option('address-only')) {
            return self::SUCCESS;
        }

        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->bot_token || ! $setting->webhook_secret) {
            $this->warn('Telegram is not set up in Settings, so no webhook was registered.');

            return self::SUCCESS;
        }
        // The tunnel's new name can take a minute or more to reach Telegram's servers, so keep trying for about two minutes.
        for ($try = 1; $try <= self::TRIES; $try++) {
            $response = rescue(fn () => Http::timeout(10)->post("https://api.telegram.org/bot{$setting->bot_token}/setWebhook", [
                'url' => "{$url}/api/telegram/webhook/{$setting->id}",
                'secret_token' => $setting->webhook_secret,
                'allowed_updates' => ['message', 'callback_query'],
            ]), null, false);
            if ($response?->json('ok')) {
                $activity->record('settings.telegram_webhook_registered', $setting, ['webhook_host' => parse_url($url, PHP_URL_HOST), 'by' => 'start-safelab']);
                $this->info('Telegram AI bot connected.');

                return self::SUCCESS;
            }
            $this->line('Telegram not ready yet ('.($response?->json('description') ?? 'no answer').'), trying again...');
            Sleep::for(5)->seconds();
        }
        $this->error('Telegram did not accept the webhook. Open Settings and press Register Webhook.');

        return self::FAILURE;
    }

    private function fromLog(string $path, int $wait): ?string
    {
        $until = time() + max(1, $wait);
        do {
            if (is_file($path) && preg_match_all('#https://[a-z0-9-]+\.trycloudflare\.com#i', (string) file_get_contents($path), $m)) {
                return end($m[0]);
            }
            sleep(1);
        } while (time() < $until);

        return null;
    }

    private function saveAppUrl(string $url): void
    {
        $env = base_path('.env');
        $text = (string) file_get_contents($env);
        $text = preg_match('/^APP_URL=.*$/m', $text)
            ? preg_replace('/^APP_URL=.*$/m', 'APP_URL='.$url, $text)
            : rtrim($text)."\nAPP_URL={$url}\n";
        file_put_contents($env, $text);
    }
}
