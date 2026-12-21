<div wire:poll.5s>
    @if($show)
        <a class="fire-alarm-bar" role="alert" href="{{ route('admin.my-safety') }}">
            <strong>{{ $alarm['practice'] ? 'Fire drill' : 'Fire alarm' }}{{ ($alarm['situation']['building'] ?? null) ? ' in '.$alarm['situation']['building'] : '' }}.</strong>
            <span>{{ $alarm['recheck'] ? 'We could not confirm you are out.' : 'Leave now'.(($alarm['situation']['muster_point'] ?? null) ? ' and go to '.$alarm['situation']['muster_point'] : '').'.' }}</span>
            <b>Open My safety</b>
        </a>
    @endif
</div>
