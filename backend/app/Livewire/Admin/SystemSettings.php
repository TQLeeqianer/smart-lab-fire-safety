<?php

namespace App\Livewire\Admin;

use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

class SystemSettings extends Component
{
    public int|float $temperatureThreshold = 45;

    public int $smokeThreshold = 450;

    public bool $flameThreshold = true;

    public int $acknowledgementTargetSeconds = 60;

    public int $responseStartTargetSeconds = 120;

    public string $telegramName = 'Ason';

    public string $telegramDefaultChatId = '';

    public string $telegramBotToken = '';

    public string $geminiApiKey = '';

    public string $aiProvider = 'claude';

    public string $anthropicApiKey = '';

    /** The AI call: who "Call Bomba" rings (a Telegram chat ID), their name, and a Groq key for speech. */
    public string $brigadeChatId = '';

    public string $brigadeName = '';

    public string $groqApiKey = '';

    public string $telegramConnectionMessage = '';

    /** The chat ID this page loaded, so a save from an old page cannot quietly undo a change made elsewhere. */
    public string $telegramLoadedChatId = '';

    public function mount(): void
    {
        $thresholds = SystemSetting::settingValue('sensor_thresholds', []);
        $this->temperatureThreshold = $thresholds['temperature_threshold'] ?? 45;
        $this->smokeThreshold = $thresholds['smoke_threshold'] ?? 450;
        $this->flameThreshold = $thresholds['flame_threshold'] ?? true;
        $trainingProfile = SystemSetting::settingValue('safety_drill_training_profile', []);
        $this->acknowledgementTargetSeconds = $trainingProfile['acknowledgement_target_seconds'] ?? 60;
        $this->responseStartTargetSeconds = $trainingProfile['response_start_target_seconds'] ?? 120;
        $telegram = TelegramBotSetting::query()->active()->latest('id')->first();
        $this->telegramName = $telegram?->name ?? 'Ason';
        $this->telegramDefaultChatId = $telegram?->default_chat_id ?? '';
        $this->telegramLoadedChatId = $this->telegramDefaultChatId;
        $this->aiProvider = $telegram?->ai_provider ?? 'claude';
        $this->brigadeChatId = (string) ($telegram?->brigade_chat_id ?? '');
        $this->brigadeName = (string) ($telegram?->brigade_name ?? '');
    }

    public function saveTelegramSettings(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'telegramName' => ['required', 'string', 'max:100'],
            'telegramDefaultChatId' => ['required', 'string', 'max:100'],
            'telegramBotToken' => ['nullable', 'string', 'min:10'],
            'geminiApiKey' => ['nullable', 'string', 'min:10'],
            'aiProvider' => ['required', 'in:claude,gemini'],
            'anthropicApiKey' => ['nullable', 'string', 'min:10'],
            'brigadeChatId' => ['nullable', 'regex:/^-?\d{3,20}$/'],
            'brigadeName' => ['nullable', 'string', 'max:120'],
            'groqApiKey' => ['nullable', 'string', 'min:10'],
        ], ['brigadeChatId.regex' => 'A Telegram chat ID is a number, such as 123456789 or -1001234567890.']);
        $existing = TelegramBotSetting::query()->active()->latest('id')->first();
        // The AI keys only power optional replies to questions; alerts need just the bot token.
        if (! $existing && $data['telegramBotToken'] === '') {
            $this->addError('telegramBotToken', 'A bot token is required for the first setup.');

            return;
        }
        $savedChatId = (string) ($existing?->default_chat_id ?? '');
        if ($existing && $savedChatId !== $this->telegramLoadedChatId && $data['telegramDefaultChatId'] === $this->telegramLoadedChatId) {
            $this->addError('telegramDefaultChatId', "The chat ID was changed to {$savedChatId} after this page was opened. Reload the page before saving.");

            return;
        }

        $setting = DB::transaction(function () use ($data, $existing): TelegramBotSetting {
            TelegramBotSetting::query()
                ->when($existing, fn ($query) => $query->whereKeyNot($existing->id))
                ->update(['is_active' => false]);
            $setting = $existing ?? new TelegramBotSetting;
            $setting->fill([
                'name' => $data['telegramName'],
                'default_chat_id' => $data['telegramDefaultChatId'],
                'gemini_model' => 'gemini-3.1-pro-preview',
                'ai_provider' => $data['aiProvider'],
                'claude_model' => 'claude-opus-5-5',
                'brigade_chat_id' => $data['brigadeChatId'] ?: null,
                'brigade_name' => trim((string) $data['brigadeName']) ?: null,
                'is_active' => true,
                'updated_by' => auth()->id(),
            ]);
            if ($data['telegramBotToken'] !== '') {
                $setting->bot_token = $data['telegramBotToken'];
            }
            if ($data['geminiApiKey'] !== '') {
                $setting->gemini_api_key = $data['geminiApiKey'];
            }
            if ($data['anthropicApiKey'] !== '') {
                $setting->anthropic_api_key = $data['anthropicApiKey'];
            }
            if ($data['groqApiKey'] !== '') {
                $setting->groq_api_key = $data['groqApiKey'];
            }
            if (! $setting->webhook_secret) {
                $setting->webhook_secret = Str::random(64);
            }
            $setting->save();

            return $setting;
        });
        $activityLogger->record('settings.telegram_bot_updated', $setting, [
            'name' => $setting->name,
            'ai_provider' => $setting->ai_provider,
            'model' => $setting->ai_provider === 'gemini' ? $setting->gemini_model : $setting->claude_model,
            'bot_token_rotated' => $data['telegramBotToken'] !== '',
            'gemini_key_rotated' => $data['geminiApiKey'] !== '',
            'anthropic_key_rotated' => $data['anthropicApiKey'] !== '',
            'groq_key_rotated' => $data['groqApiKey'] !== '',
            'brigade_contact' => $setting->brigade_chat_id ? ($setting->brigade_name ?: 'set') : null,
        ]);
        $this->telegramBotToken = '';
        $this->geminiApiKey = '';
        $this->anthropicApiKey = '';
        $this->groqApiKey = '';
        $this->telegramLoadedChatId = (string) $setting->default_chat_id;
        // Test the bot straight away, so the page never asks for a test that has already been done.
        $username = $this->checkTelegramConnection($setting, $activityLogger);
        if ($username === null && $data['telegramBotToken'] !== '') {
            $setting->update(['tested_at' => null]);
        }
        $this->telegramConnectionMessage = $username !== null
            ? "Settings saved. Connected to @{$username}. If the public URL (APP_URL) has changed, press Register Webhook so the bot can receive messages."
            : '';
        $this->dispatch('settings-saved');
    }

    public function testTelegramConnection(ActivityLogger $activityLogger): void
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting) {
            $this->addError('telegramConnection', 'Save the Telegram configuration first.');

            return;
        }
        $username = $this->checkTelegramConnection($setting, $activityLogger);
        $this->telegramConnectionMessage = $username !== null ? "Connected to @{$username}." : '';
    }

    /** Calls Telegram getMe. Returns the bot's username, or null after showing the error. */
    private function checkTelegramConnection(TelegramBotSetting $setting, ActivityLogger $activityLogger): ?string
    {
        try {
            $response = Http::timeout(8)
                ->get("https://api.telegram.org/bot{$setting->bot_token}/getMe")
                ->throw();
        } catch (\Throwable $exception) {
            report($exception);
            $activityLogger->record('settings.telegram_connection_tested', $setting, ['success' => false]);
            $this->addError('telegramConnection', 'Connection failed. Check the bot token and internet connection.');

            return null;
        }
        $username = (string) data_get($response->json(), 'result.username', 'Telegram bot');
        $setting->update(['tested_at' => now()]);
        $activityLogger->record('settings.telegram_connection_tested', $setting, [
            'success' => true,
            'bot_username' => $username,
        ]);

        return $username;
    }

    public function rotateTelegramWebhookSecret(ActivityLogger $activityLogger): void
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting) {
            $this->addError('telegramConnection', 'Save the Telegram configuration first.');

            return;
        }

        $setting->update(['webhook_secret' => Str::random(64), 'updated_by' => auth()->id()]);
        $activityLogger->record('settings.telegram_webhook_secret_rotated', $setting);
        $this->telegramConnectionMessage = 'Webhook secret rotated. Register the webhook again before receiving commands.';
    }

    public function registerTelegramWebhook(ActivityLogger $activityLogger): void
    {
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting) {
            $this->addError('telegramConnection', 'Save the Telegram configuration first.');

            return;
        }
        $baseUrl = rtrim((string) config('app.url'), '/');
        if (! str_starts_with($baseUrl, 'https://')) {
            $this->addError('telegramConnection', 'Telegram requires a publicly reachable HTTPS APP_URL for webhooks.');

            return;
        }

        $webhookUrl = "{$baseUrl}/api/telegram/webhook/{$setting->id}";
        try {
            Http::timeout(8)->post("https://api.telegram.org/bot{$setting->bot_token}/setWebhook", [
                'url' => $webhookUrl,
                'secret_token' => $setting->webhook_secret,
                'allowed_updates' => ['message', 'callback_query'], // callback_query: the buttons under alert messages
            ])->throw();
        } catch (\Throwable $exception) {
            report($exception);
            $this->addError('telegramConnection', 'Webhook registration failed. Check the bot token and public HTTPS URL.');

            return;
        }
        $activityLogger->record('settings.telegram_webhook_registered', $setting, [
            'webhook_host' => parse_url($baseUrl, PHP_URL_HOST),
        ]);
        $this->telegramConnectionMessage = 'Telegram AI webhook registered successfully.';
    }

    public function saveSensorThresholds(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'temperatureThreshold' => ['required', 'numeric', 'gt:0', 'lte:125'],
            'smokeThreshold' => ['required', 'integer', 'min:0', 'max:4095'],
            'flameThreshold' => ['required', 'boolean'],
        ]);
        $setting = SystemSetting::putValue('sensor_thresholds', [
            'temperature_threshold' => (float) $data['temperatureThreshold'],
            'smoke_threshold' => (int) $data['smokeThreshold'],
            'flame_threshold' => (bool) $data['flameThreshold'],
        ], updatedBy: auth()->id());
        $activityLogger->record('settings.sensor_thresholds_updated', $setting);
        $this->dispatch('settings-saved');
    }

    public function saveTrainingTargets(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'acknowledgementTargetSeconds' => ['required', 'integer', 'min:1', 'max:3600'],
            'responseStartTargetSeconds' => ['required', 'integer', 'min:1', 'max:7200'],
        ]);
        $current = SystemSetting::settingValue('safety_drill_training_profile', ['version' => 0]);
        $setting = SystemSetting::putValue('safety_drill_training_profile', [
            'version' => ((int) ($current['version'] ?? 0)) + 1,
            'acknowledgement_target_seconds' => (int) $data['acknowledgementTargetSeconds'],
            'response_start_target_seconds' => (int) $data['responseStartTargetSeconds'],
        ], updatedBy: auth()->id());
        $activityLogger->record('settings.safety_drill_training_profile_updated', $setting);
        $this->dispatch('settings-saved');
    }

    public function render(): View
    {
        $telegram = TelegramBotSetting::query()->active()->latest('id')->first();

        return view('livewire.admin.system-settings', [
            'telegramConfigured' => $telegram
                ? (bool) $telegram->bot_token && (bool) $telegram->default_chat_id
                : (bool) config('services.telegram.bot_token') && (bool) config('services.telegram.chat_id'),
            'geminiConfigured' => (bool) $telegram?->gemini_api_key,
            'claudeConfigured' => (bool) $telegram?->anthropic_api_key,
            'groqConfigured' => (bool) $telegram?->groq_api_key,
            'telegramTestedAt' => $telegram?->tested_at,
            'deviceKeyConfigured' => (bool) config('services.device.api_key'),
        ]);
    }
}
