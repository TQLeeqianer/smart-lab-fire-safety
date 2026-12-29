<section class="door-check-in" lang="{{ $language }}" aria-labelledby="door-check-in-title" x-data="doorScanner($wire)">
    <h2 id="door-check-in-title">{{ $t['title'] }}</h2>
    @if($current)
        <p class="door-check-in__now" role="status"><i data-lucide="map-pin-check"></i><span><strong>{{ str_replace(':room', $current->room?->name ?? '', $t['inside']) }}</strong><small>{{ str_replace(':time', $current->signed_in_at->local()->format('H:i'), $t['since']) }}</small></span></p>
    @endif
    @if($notice)<p class="door-check-in__notice" role="status">{{ $notice }}</p>@endif
    @if($problem)<p class="door-check-in__problem" role="alert">{{ $problem }}</p>@endif

    @if($confirmingLeave && $current)
        <div class="door-check-in__leave" wire:key="door-leave" role="alertdialog" aria-label="{{ $t['leaving'] }}">
            <strong>{{ $t['leaving'] }}</strong>
            <button type="button" class="apple-primary-button" wire:click="leave">{{ $t['sign_out'] }}</button>
            <button type="button" class="apple-secondary-button" wire:click="stay">{{ $t['stay'] }}</button>
        </div>
    @else
        <div class="door-check-in__actions" wire:key="door-actions" x-show="! open">
            <button type="button" class="apple-primary-button" x-on:click="start()" x-bind:disabled="busy"><i data-lucide="scan-line"></i><span x-text="busy ? @js($t['working']) : @js($t['scan'])">{{ $t['scan'] }}</span></button>
            @if($current)<button type="button" class="apple-secondary-button" wire:click="leave" wire:confirm="{{ $t['leaving'] }}">{{ $t['sign_out'] }}</button>@endif
        </div>
    @endif

    <div class="door-check-in__scanner" wire:key="door-scanner" x-show="open" x-cloak wire:ignore>
        <div class="door-check-in__camera" x-show="camera"><video x-ref="video" playsinline muted autoplay></video><span aria-hidden="true"></span></div>
        <p x-show="camera">{{ $t['point'] }}</p>
        <p x-show="blocked" role="alert">{{ $t['no_camera'] }}</p>
        <p x-show="unreadable" role="alert">{{ $t['unreadable'] }}</p>
        <label class="apple-secondary-button">{{ $t['photo'] }}<input type="file" x-ref="photo" accept="image/*" capture="environment" x-on:change="photo($event)"></label>
        <button type="button" class="apple-secondary-button" x-on:click="stop()">{{ $t['cancel'] }}</button>
    </div>

    <h3>{{ $t['records'] }}</h3>
    @forelse($records as $record)
        <article class="door-check-in__record" wire:key="presence-{{ $record->id }}">
            <span><strong>{{ $record->room?->name ?? '-' }}</strong>@if($record->labClass)<small>{{ $record->labClass->name }}</small>@endif</span>
            <span><b>{{ $record->signed_in_at->local()->format('j/n/Y') }}</b><small>{{ $record->signed_in_at->local()->format('H:i') }} – {{ $record->signed_out_at ? $record->signed_out_at->local()->format('H:i') : ($current?->is($record) ? $t['now'] : $t['no_sign_out']) }}</small></span>
        </article>
    @empty
        <p class="door-check-in__empty">{{ $t['no_records'] }}</p>
    @endforelse
</section>
