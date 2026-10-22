@props(['icon' => 'circle-alert', 'title', 'actionUrl' => null, 'actionLabel' => null, 'tone' => 'accent'])
{{-- Tells the user what to do next instead of leaving an empty or half-finished page. --}}
<section {{ $attributes->class(['apple-next-step', 'is-'.$tone]) }}>
    <span class="apple-next-step__icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
    <div class="apple-next-step__text"><strong>{{ $title }}</strong>@if(trim($slot))<p>{{ $slot }}</p>@endif</div>
    @if($actionUrl && $actionLabel)<a wire:navigate class="apple-primary-button" href="{{ $actionUrl }}">{{ $actionLabel }}</a>@endif
</section>
