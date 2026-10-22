<div class="alert-watch" wire:poll.5s="check">
    @foreach($alerts as $alert)
        <section class="alert-watch__toast is-{{ strtolower($alert->severity_level) }}" role="alert" wire:key="alert-watch-{{ $alert->id }}">
            <i data-lucide="{{ in_array($alert->severity_level, ['Critical', 'High'], true) ? 'triangle-alert' : 'activity' }}"></i>
            <div><strong>New alert: {{ $alert->alert_type }}</strong><span>{{ $alert->sensorNode?->area?->name ?? $alert->sensorNode?->location ?? 'Unknown room' }} &middot; {{ $alert->sensorNode?->node_code ?? '--' }} &middot; {{ $alert->triggered_at->local()->format('H:i:s') }}</span></div>
            <a wire:navigate class="apple-primary-button" href="{{ route('admin.alerts', ['alert' => $alert->id]) }}">Open</a>
            <button type="button" class="alert-watch__close" wire:click="dismiss({{ $alert->id }})" aria-label="Dismiss"><i data-lucide="x"></i></button>
        </section>
    @endforeach
</div>
