@props(['advice', 'addUrl' => null])
<section {{ $attributes->class(['fire-advice', 'is-danger' => ! $advice['water']]) }} aria-label="How to put out a fire here">
    <header><span><i data-lucide="{{ $advice['water'] ? 'droplet' : 'droplet-off' }}"></i></span><div><h3>{{ $advice['headline'] }}</h3><p>Take: <b>{{ $advice['extinguisher'] }}</b></p></div></header>
    @foreach($advice['hazards'] as $hazard)
        <div class="fire-advice__hazard"><b>{{ $hazard['label'] }}</b><small>{{ implode(', ', $hazard['items']) }}</small><p>{{ $hazard['advice'] }}</p></div>
    @endforeach
    @if($advice['equipment'])
        @php($nearest = $advice['equipment'][0])
        <p class="fire-advice__nearest"><i data-lucide="fire-extinguisher"></i><span>Nearest: <b>{{ $nearest['name'] }}</b>@if($nearest['metres'] !== null), {{ $nearest['metres'] }} m from the sensor @endif @if(count($advice['equipment']) > 1)&middot; also {{ collect($advice['equipment'])->skip(1)->pluck('name')->implode(', ') }}@endif</span></p>
    @else
        <p class="fire-advice__nearest is-missing"><i data-lucide="fire-extinguisher"></i><span>No extinguisher is recorded in this room.@if($addUrl) <a wire:navigate href="{{ $addUrl }}">Add one</a> so responders can find it.@endif</span></p>
    @endif
    <p class="fire-advice__leave">{{ $advice['leave'] }}</p>
</section>
