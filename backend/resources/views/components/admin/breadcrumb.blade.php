@props(['items' => []])
{{-- Where you are, e.g. Places › Science Block › Instrument Room. Items: [label, url|null]. --}}
<nav class="apple-breadcrumb" aria-label="Breadcrumb">
    @foreach($items as [$label, $url])
        @if(! $loop->first)<i data-lucide="chevron-right" aria-hidden="true"></i>@endif
        @if($url && ! $loop->last)
            <a wire:navigate href="{{ $url }}">{{ $label }}</a>
        @else
            <span @if($loop->last) aria-current="page" @endif>{{ $label }}</span>
        @endif
    @endforeach
</nav>
