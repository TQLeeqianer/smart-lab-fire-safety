@props(['advice', 'addUrl' => null])
<section {{ $attributes->class(['fire-advice', 'is-danger' => ! $advice['water']]) }} aria-label="How to put out a fire here">
    <header><span><i data-lucide="{{ $advice['water'] ? 'droplet' : 'droplet-off' }}"></i></span><div><h3>{{ $advice['headline'] }}</h3><p>Take: <b>{{ $advice['extinguisher'] }}</b></p></div></header>
    @foreach($advice['hazards'] as $hazard)
        <div class="fire-advice__hazard"><b>{{ $hazard['label'] }}</b><small>{{ implode(', ', $hazard['items']) }}</small><p>{{ $hazard['advice'] }}</p></div>
    @endforeach
    @if($advice['unrecorded'] ?? [])
        <p class="fire-advice__unknown"><i data-lucide="circle-help"></i><span><b>Not recorded: what is inside {{ implode(', ', $advice['unrecorded']) }} and how much.</b> Treat {{ count($advice['unrecorded']) === 1 ? 'it' : 'them' }} as flammable until someone checks.@if($addUrl) <a wire:navigate href="{{ $addUrl }}">Fill it in</a>.@endif</span></p>
    @endif
    @if($advice['equipment'])
        @php($nearest = $advice['equipment'][0])
        <p class="fire-advice__nearest"><i data-lucide="fire-extinguisher"></i><span>Nearest: <b>{{ $nearest['name'] }}</b>@if($nearest['metres'] !== null), {{ $nearest['metres'] }} m from the sensor @endif @if(count($advice['equipment']) > 1)&middot; also {{ collect($advice['equipment'])->skip(1)->pluck('name')->implode(', ') }}@endif</span></p>
    @else
        <p class="fire-advice__nearest is-missing"><i data-lucide="fire-extinguisher"></i><span>No extinguisher is recorded in this room.@if($addUrl) <a wire:navigate href="{{ $addUrl }}">Add one</a> so responders can find it.@endif</span></p>
    @endif
    <p class="fire-advice__leave">{{ $advice['leave'] }}</p>
    @if($advice['review'] ?? null)<p class="fire-advice__review">{{ $advice['review'] }}</p>@endif
</section>
