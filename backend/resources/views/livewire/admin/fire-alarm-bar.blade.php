<div wire:poll.5s="check">
    @if($show)
        @php($building = $alarm['situation']['building'] ?? null)
        @php($place = $alarm['situation']['muster_point'] ?? null)
        @php($kind = $alarm['practice'] ? 'drill' : 'fire')
        <a class="fire-alarm-bar" role="alert" href="{{ route('admin.my-safety') }}">
            <strong>{{ $building ? str_replace(':building', $building, $t[$kind.'_in']) : $t[$kind] }}</strong>
            <span>{{ $alarm['recheck'] ? $t['recheck'] : ($place ? str_replace(':place', $place, $t['leave_to']) : $t['leave']) }}</span>
            <b>{{ $t['open'] }}</b>
        </a>
    @endif
</div>
