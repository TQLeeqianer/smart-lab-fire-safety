<?php

namespace App\Console\Commands;

use App\Http\Controllers\TelegramWebhookController;
use App\Models\TelegramBotSetting;
use App\Services\TelegramShortcuts;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/**
 * Lets the Telegram bot work with no public address: this computer asks Telegram for new messages and button presses,
 * instead of Telegram calling in through the tunnel. Each one goes through the same code as the webhook. Telegram
 * allows only one of the two at a time, so a webhook that is still registered is removed here.
 */
class PollTelegram extends Command
{
    /** When the last answer from Telegram came in, so a check can tell whether this is running. */
    public const HEARTBEAT = 'telegram:poll-heartbeat';

    /** Seconds Telegram holds a request open. Short, so a dropped hotspot is noticed quickly. */
    private const HOLD = 10;

    protected $signature = 'telegram:poll {--once : ask once and stop}';

    protected $description = 'Fetch Telegram messages and button presses from this computer, without a public address or tunnel';

    public function handle(): int
    {
        $offset = 0;
        $working = null;
        do {
            $setting = rescue(fn () => TelegramBotSetting::query()->active()->latest('id')->first());
            $response = $setting?->bot_token && $setting->webhook_secret ? $this->fetch($setting, $offset) : null;
            if ($response?->status() === 409) {
                $this->line('Telegram still sends to a web address. Switching it to this computer...');
                $this->callApi($setting, 'deleteWebhook', ['drop_pending_updates' => false]);
            }
            $ok = $response?->json('ok') === true;
            if ($ok !== $working) {
                $ok ? $this->info(now()->local()->format('H:i:s').' Telegram bot connected to this computer.') : $this->warn(now()->local()->format('H:i:s').' Telegram not reachable, trying again...');
                $working = $ok;
                if ($ok) {
                    $this->callApi($setting, 'setMyCommands', ['commands' => TelegramShortcuts::commands()]);
                }
            }
            if (! $ok) {
                if (! $this->option('once')) {
                    Sleep::for(2)->seconds();
                }

                continue;
            }
            rescue(fn () => Cache::put(self::HEARTBEAT, now()->toIso8601String(), 300));
            foreach ((array) $response->json('result') as $update) {
                $offset = max($offset, (int) ($update['update_id'] ?? 0) + 1);
                // One update that fails is reported and skipped, so it cannot block the ones after it.
                rescue(fn () => $this->pass($setting, $update));
            }
            if ($this->option('once') && $offset > 0) {
                $this->fetch($setting, $offset, 0); // tells Telegram these were taken
            }
        } while (! $this->option('once'));

        return $working ? self::SUCCESS : self::FAILURE;
    }

    private function fetch(TelegramBotSetting $setting, int $offset, int $hold = self::HOLD): ?Response
    {
        return $this->callApi($setting, 'getUpdates', [
            'offset' => $offset,
            'timeout' => $this->option('once') ? 0 : $hold,
            'allowed_updates' => ['message', 'callback_query'],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function callApi(TelegramBotSetting $setting, string $method, array $data): ?Response
    {
        // Not reported: the error text would hold the bot's address, and a dropped connection is simply tried again.
        return rescue(fn () => Http::connectTimeout(5)->timeout(self::HOLD + 5)->post("https://api.telegram.org/bot{$setting->bot_token}/{$method}", $data), null, false);
    }

    /** @param array<string, mixed> $update */
    private function pass(TelegramBotSetting $setting, array $update): void
    {
        $request = Request::create("/api/telegram/webhook/{$setting->id}", 'POST', $update);
        $request->headers->set('X-Telegram-Bot-Api-Secret-Token', $setting->webhook_secret);
        app()->call([app(TelegramWebhookController::class), '__invoke'], ['request' => $request, 'setting' => $setting]);
    }
}
