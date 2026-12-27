<div class="apple-settings-page apple-system-settings">
    <header class="apple-page-header apple-settings-header"><div><span class="apple-settings-eyebrow">ADMINISTRATION</span><h1>Settings</h1><p>Review the external services that keep monitoring, alerts, and hardware communication available.</p></div><span class="apple-settings-mark"><i data-lucide="settings-2"></i></span></header>
    <header><h1>Alert Delivery</h1><p>Channels used when SafeLab must reach personnel outside the app.</p></header>
    <section class="apple-settings-card">
        <article><span><i data-lucide="send"></i></span><div><h2>Telegram Emergency Channel</h2><p>Telegram remains as an out-of-app backup channel when the mobile app is closed, muted, or temporarily unreachable.</p></div><b class="{{ $telegramConfigured ? 'is-configured' : 'is-unconfigured' }}">{{ $telegramConfigured ? 'Active' : 'Not configured' }}</b></article>
        <form wire:submit="saveTelegramSettings" class="apple-settings-form">
            <div class="apple-settings-form-grid">
                <label><span>Bot display name</span><input wire:model="telegramName" type="text" autocomplete="off">@error('telegramName')<small>{{ $message }}</small>@enderror</label>
                <label><span>Default Telegram Chat ID</span><input wire:model="telegramDefaultChatId" type="text" autocomplete="off">@error('telegramDefaultChatId')<small>{{ $message }}</small>@enderror</label>
                <label><span>New Bot Token</span><input wire:model="telegramBotToken" type="password" autocomplete="new-password" placeholder="Leave blank to keep current token">@error('telegramBotToken')<small>{{ $message }}</small>@enderror</label>
                <label><span>AI for questions in Telegram</span><select wire:model="aiProvider"><option value="claude">Claude (claude-opus-5-5)</option><option value="gemini">Gemini (gemini-3.1-pro-preview)</option></select>@error('aiProvider')<small>{{ $message }}</small>@enderror</label>
                <label><span>New Anthropic API Key (Claude){{ $claudeConfigured ? ' · saved' : '' }}</span><input wire:model="anthropicApiKey" type="password" autocomplete="new-password" placeholder="Leave blank to keep the current key">@error('anthropicApiKey')<small>{{ $message }}</small>@enderror</label>
                <label><span>New Gemini API Key (optional){{ $geminiConfigured ? ' · saved' : '' }}</span><input wire:model="geminiApiKey" type="password" autocomplete="new-password" placeholder="Leave blank to keep the current key">@error('geminiApiKey')<small>{{ $message }}</small>@enderror</label>
                <label><span>Fire brigade contact for "Call Bomba" (Telegram chat ID)</span><input wire:model="brigadeChatId" type="text" inputmode="numeric" autocomplete="off" placeholder="They send any message to the bot to see their ID">@error('brigadeChatId')<small>{{ $message }}</small>@enderror</label>
                <label><span>Fire brigade contact name</span><input wire:model="brigadeName" type="text" autocomplete="off" placeholder="e.g. Bomba Shah Alam">@error('brigadeName')<small>{{ $message }}</small>@enderror</label>
                <label><span>New Groq API Key (voice messages and AI call, optional){{ $groqConfigured ? ' · saved' : '' }}</span><input wire:model="groqApiKey" type="password" autocomplete="new-password" placeholder="Without it the bot cannot hear voice messages">@error('groqApiKey')<small>{{ $message }}</small>@enderror</label>
                <div class="apple-setting-field"><span>Secrets</span><b>{{ $telegramConfigured ? (($claudeConfigured || $geminiConfigured) ? 'Encrypted and configured' : 'Bot token configured, AI off (keyword answers only)') : 'Setup required' }}</b></div>
            </div>
            @error('telegramConnection')<small>{{ $message }}</small>@enderror
            @if($telegramConnectionMessage !== '')<p class="apple-inline-message">{{ $telegramConnectionMessage }}</p>@endif
            <div class="apple-settings-card-action">
                <button class="apple-secondary-button" type="button" wire:click="testTelegramConnection" data-help="telegram-test"><i data-lucide="plug-zap"></i>Test Connection</button>
                <button class="apple-secondary-button" type="button" wire:click="rotateTelegramWebhookSecret" wire:confirm="Rotate the webhook secret? Telegram commands stop working until you register the webhook again."><i data-lucide="rotate-cw"></i>Rotate Webhook Secret</button>
                <button class="apple-secondary-button" type="button" wire:click="registerTelegramWebhook"><i data-lucide="webhook"></i>Register Webhook</button>
                <button class="apple-primary-button" type="submit"><i data-lucide="save"></i>Save Telegram AI</button>
            </div>
        </form>
        <div class="apple-settings-reasons"><article><i data-lucide="smartphone"></i><div><h3>Independent backup</h3><p>Alerts can still arrive when SafeLab Monitor is not open.</p></div></article><article><i data-lucide="siren"></i><div><h3>Fast escalation</h3><p>High-severity incidents reach the configured emergency group immediately.</p></div></article><article><i data-lucide="history"></i><div><h3>Traceable delivery</h3><p>Every send attempt and delivery history is retained in Notification Logs.</p></div></article></div>
        <div class="apple-settings-card-action"><a wire:navigate class="apple-secondary-link" href="{{ route('admin.notifications.sent') }}"><i data-lucide="list-checks"></i>Review delivery logs</a></div>
    </section>
    <header><h1>Sensor keys</h1><p>How readings from the ESP32 boards are checked.</p></header>
    <section class="apple-settings-card apple-settings-list"><article><span><i data-lucide="key-round"></i></span><div><h2>One key per sensor</h2><p>Each board signs its readings with its own device key, shown once when the sensor is added. A lost key is replaced with Rotate key on All sensors.</p></div><a wire:navigate class="apple-secondary-button" href="{{ route('admin.sensor-nodes') }}">Open All sensors</a></article></section>
    <header><h1>Alarm levels</h1><p>When a sensor raises a fire alert.</p></header>
    <section class="apple-settings-card apple-settings-list"><article><span><i data-lucide="sliders-horizontal"></i></span><div><h2>Set on All sensors</h2><p>The system-wide levels and the sensors that use their own are edited together on All sensors, beside each sensor's readings.</p></div><a wire:navigate class="apple-secondary-button" href="{{ route('admin.sensor-nodes') }}#alarm-levels">Open alarm levels</a></article></section>
    <header><h1>Drill time targets</h1><p>Set on the Drills page, next to the drills they score.</p></header>
    <section class="apple-settings-card apple-settings-list"><article><span><i data-lucide="list-checks"></i></span><div><h2>Set on Drills</h2><p>Plan drills and set their time targets on the Drills page.</p></div><a wire:navigate class="apple-secondary-button" href="{{ route('admin.drills') }}">Open Drills</a></article></section>
    @if(auth()->user()?->hasPermission('sensor.manage'))
        <header><h1>Device Simulator</h1><p>Test the whole alert flow with a virtual board, without touching the real sensors.</p></header>
        <section class="apple-settings-card"><article><span><i data-lucide="cpu"></i></span><div><h2>Virtual ESP32</h2><p>A virtual board sends readings with its device key through the same API as the real one, so alerts, notifications and the 3D room react exactly as they will for real.</p></div><a wire:navigate class="apple-primary-button" href="{{ route('admin.device-simulator') }}">Open simulator</a></article></section>
    @endif
</div>
