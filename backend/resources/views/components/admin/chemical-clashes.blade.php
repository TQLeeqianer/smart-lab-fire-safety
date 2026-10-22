@props(['clashes'])
@php($labels = collect(\App\Services\ChemicalStorage::GROUPS)->map(fn (array $group) => $group['label']))
<ul {{ $attributes->class(['chemical-clashes']) }}>
    @foreach($clashes as $clash)
        <li>
            <p class="chemical-clashes__pair"><i data-lucide="triangle-alert"></i><span><span><b>{{ $clash['a']->asset_name }}</b> and <b>{{ $clash['b']->asset_name }}</b></span><small>{{ $labels[$clash['groups'][0]] }} next to {{ strtolower($labels[$clash['groups'][1]]) }}</small></span></p>
            <p>{{ $clash['why'] }} <strong>{{ $clash['fix'] }}</strong></p>
        </li>
    @endforeach
</ul>
