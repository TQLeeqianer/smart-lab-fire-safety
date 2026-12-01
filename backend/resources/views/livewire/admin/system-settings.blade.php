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
    <header><h1>Device Ingestion</h1><p>Security status for readings sent by ESP32 sensor nodes.</p></header>
    <section class="apple-settings-card apple-settings-list"><article><span><i data-lucide="key-round"></i></span><div><h2>Device Ingestion Key</h2><p>Authenticates sensor readings before they enter the safety database.</p></div><b>{{ $deviceKeyConfigured ? 'Configured securely' : 'Not configured' }}</b></article></section>
    <header data-help="sensor-policy"><h1>Sensor Policy</h1><p>Global alert thresholds and the fixed device reporting cadence.</p></header>
    <section class="apple-settings-card">
        <form wire:submit="saveSensorThresholds" wire:confirm="Apply these thresholds to every sensor that follows the global policy? New alerts use them immediately." class="apple-settings-form">
            <div class="apple-settings-form-grid">
                <label><span>Temperature threshold (C)</span><input wire:model="temperatureThreshold" type="number" min="0.01" max="125" step="0.01">@error('temperatureThreshold')<small>{{ $message }}</small>@enderror</label>
                <label><span>Smoke threshold</span><input wire:model="smokeThreshold" type="number" min="0" max="4095">@error('smokeThreshold')<small>{{ $message }}</small>@enderror</label>
                <label class="apple-setting-toggle"><input wire:model="flameThreshold" type="checkbox"><span>Trigger an alert when flame is detected</span></label>
            </div>
            <div class="apple-settings-reasons"><article><i data-lucide="activity"></i><div><h3>Normal monitoring</h3><p>Reading every 30 seconds and heartbeat every 10 seconds.</p></div></article><article><i data-lucide="siren"></i><div><h3>Incident mode</h3><p>Reading every 2 seconds while a hazard remains active.</p></div></article><article><i data-lucide="wifi-off"></i><div><h3>Offline detection</h3><p>A node is considered offline after 60 seconds without heartbeat.</p></div></article></div>
            <div class="apple-settings-card-action"><button class="apple-primary-button" type="submit"><i data-lucide="save"></i>Save sensor policy</button></div>
        </form>
    </section>
    <header data-help="drill-targets"><h1>Safety Drill Training Targets</h1><p>Timing targets are snapshotted when a drill starts. Rubric weights remain fixed.</p></header>
    <section class="apple-settings-card">
        <form wire:submit="saveTrainingTargets" class="apple-settings-form">
            <div class="apple-settings-form-grid">
                <label><span>Acknowledgement target (seconds)</span><input wire:model="acknowledgementTargetSeconds" type="number" min="1" max="3600">@error('acknowledgementTargetSeconds')<small>{{ $message }}</small>@enderror</label>
                <label><span>Response-start target (seconds)</span><input wire:model="responseStartTargetSeconds" type="number" min="1" max="7200">@error('responseStartTargetSeconds')<small>{{ $message }}</small>@enderror</label>
            </div>
            <div class="apple-settings-card-action"><button class="apple-primary-button" type="submit"><i data-lucide="save"></i>Save training targets</button></div>
        </form>
    </section>
    @if(auth()->user()?->hasPermission('sensor.manage'))
        <header><h1>Device Simulator</h1><p>Test the whole alert flow before the ESP32 boards arrive.</p></header>
        <section class="apple-settings-card"><article><span><i data-lucide="cpu"></i></span><div><h2>Virtual ESP32</h2><p>A virtual board sends readings with its device key through the same API as the real one, so alerts, notifications and the 3D room react exactly as they will for real.</p></div><a wire:navigate class="apple-primary-button" href="{{ route('admin.device-simulator') }}">Open simulator</a></article></section>
    @endif
    <header><h1>Building Layouts <small>PLANNED</small></h1><p>Camera-assisted layout mapping remains a planned future enhancement.</p></header>
</div>
