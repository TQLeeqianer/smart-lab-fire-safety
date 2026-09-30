<div class="apple-directory-page apple-simulator-page">
    <header class="apple-page-header"><div><h1>Demo Sensor Simulator</h1><p>DEMO MODE: creates clearly labelled simulated readings and alerts.</p></div></header>
    <section class="apple-settings-card apple-simulator-card">
        <div class="apple-simulator-settings">
            <label><span>Target sensor node</span><select wire:model="nodeId"><option value="">Use first available node</option>@foreach($nodes as $node)<option value="{{ $node->id }}">{{ $node->node_code }} - {{ $node->location }}</option>@endforeach</select></label>
            <label class="apple-checkbox-field"><input type="checkbox" wire:model="sendTelegram"><span>Send Telegram notification</span></label>
        </div>
        <div class="apple-simulator-actions"><button class="apple-filter-button" wire:click="run('normal')">Normal Reading</button><button class="apple-filter-button" wire:click="run('temperature')">High Temperature</button><button class="apple-filter-button" wire:click="run('smoke')">High Smoke</button><button class="apple-primary-button" wire:click="run('flame')">Flame Detected</button></div>
        @if($message)
            <div class="apple-simulator-result">
                <p>{{ $message }}</p>
                @if($presentationHandoffMessage)<p class="apple-simulator-guidance">{{ $presentationHandoffMessage }}</p>@endif
                <div class="apple-header-actions">
                    <a wire:navigate class="apple-filter-button" href="{{ route('admin.dashboard') }}">Open Dashboard</a>
                    <a wire:navigate class="apple-filter-button" href="{{ route('admin.alerts') }}">Open Alerts</a>
                    @if($presentationUrl)<a class="apple-primary-button" href="{{ $presentationUrl }}" target="_blank" rel="noopener">Open Presentation Mode</a>@endif
                </div>
            </div>
        @endif
    </section>
    <section class="apple-settings-card apple-simulator-card apple-simulator-danger"><div><h2>Clear simulated data</h2><p>Only data labelled <b>simulation</b> will be removed. Real device data is protected.</p></div><button class="apple-delete-button" wire:click="clearDemoData" wire:confirm="Clear all simulated readings and alerts?">Clear Demo Data</button></section>
</div>
