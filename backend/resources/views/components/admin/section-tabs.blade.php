@props(['tabs' => [], 'label' => 'Sections'])
{{-- Segmented links between sibling pages. Tabs: [label, url, active, count?]. --}}
<nav class="apple-section-tabs" aria-label="{{ $label }}">
    @foreach($tabs as $tab)
        <a wire:navigate href="{{ $tab[1] }}" class="{{ $tab[2] ? 'is-active' : '' }}" @if($tab[2]) aria-current="page" @endif>{{ $tab[0] }}@if(($tab[3] ?? 0) > 0)<b class="apple-section-tabs__count">{{ $tab[3] }}</b>@endif</a>
    @endforeach
</nav>
