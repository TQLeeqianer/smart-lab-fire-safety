@extends('layouts.admin', ['title' => 'Set up '.$building->name.' | SafeLab Sentinel'])
@section('content')
@php($canAddEquipment = auth()->user()->hasPermission('asset.manage'))
@php($canAddSensors = auth()->user()->hasPermission('sensor.manage'))
<div class="apple-collection-page setup-wizard">
    <header class="apple-page-header">
        <div>
            <x-admin.breadcrumb :items="[['Places', route('admin.places')], [$building->name, route('admin.buildings.twin', $building)], ['Setup', null]]" />
            <h1>Set up {{ $building->name }}</h1>
            <p>{{ $setup['done'] }} of {{ $setup['total'] }} steps done. Each step opens the tool that does the job; come back here to see what is left.</p>
        </div>
    </header>

    <div class="setup-wizard__layout">
        <nav class="setup-wizard__steps" aria-label="Setup steps">
            @foreach($setup['steps'] as $key => $item)
                <a wire:navigate href="{{ route('admin.buildings.setup', [$building, 'step' => $key]) }}" class="{{ $step === $key ? 'is-current' : '' }} {{ $item['done'] ? 'is-done' : '' }}" @if($step === $key) aria-current="step" @endif>
                    <b>@if($item['done'])<i data-lucide="circle-check" aria-label="Done"></i>@else{{ $loop->iteration }}@endif</b>
                    <span><strong>{{ $item['label'] }}</strong><small>{{ $item['detail'] }}</small></span>
                </a>
            @endforeach
        </nav>

        <section class="setup-wizard__panel">
            <span class="setup-wizard__eyebrow">Step {{ $number }} of {{ $setup['total'] }}</span>
            @switch($step)
                @case('plan')
                    <h2>Upload a floor plan</h2>
                    <p>Use a photo, scan or drawing of each floor. The system looks for rooms on it in the next step.</p>
                    <ul class="setup-wizard__list">
                        @forelse($setup['plans'] as $plan)
                            <li><span><strong>{{ $plan->floor_label ?: $plan->name }}</strong><small>{{ $plan->name }}</small></span><span class="places-status {{ $plan->isPublished() ? 'is-success' : 'is-warning' }}">{{ $plan->isPublished() ? 'Published' : 'Draft' }}</span></li>
                        @empty
                            <li class="is-empty">No floor plan yet.</li>
                        @endforelse
                    </ul>
                    <div class="setup-wizard__actions"><a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.floor-plans.import', $building) }}"><i data-lucide="upload"></i>{{ $setup['plans']->isEmpty() ? 'Upload floor plan' : 'Upload another floor' }}</a></div>
                    @break
                @case('rooms')
                    <h2>Mark the rooms on the plan</h2>
                    <p>Each room needs an outline on the floor plan so it can be shown in 3D and linked to its sensors. Rooms are listed here once they are added to the building.</p>
                    <ul class="setup-wizard__list">
                        @forelse($setup['roomList'] as $row)
                            <li><span><strong>{{ $row['room']->name }}</strong><small>{{ $row['room']->room_code ?: $row['room']->code }} &middot; {{ $row['room']->floor ?: 'Floor not set' }}</small></span><span class="places-status {{ $row['mapped'] ? 'is-success' : 'is-warning' }}">{{ $row['mapped'] ? 'On the plan' : 'Not on the plan' }}</span></li>
                        @empty
                            <li class="is-empty">This building has no rooms yet.</li>
                        @endforelse
                    </ul>
                    <div class="setup-wizard__actions"><a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.floor-plans.import', $building) }}"><i data-lucide="pencil"></i>Mark rooms on the plan</a><a wire:navigate class="apple-secondary-button" href="{{ route('admin.operations') }}"><i data-lucide="plus"></i>Add a room</a></div>
                    @break
                @case('sensors')
                    <h2>Place the sensors</h2>
                    <p>A room is only watched when it has a sensor placed on its plan. Add the sensor first, then click where it is installed.</p>
                    <ul class="setup-wizard__list">
                        @forelse($setup['roomList'] as $row)
                            <li><span><strong>{{ $row['room']->name }}</strong><small>{{ $row['placedSensors'] }} of {{ $row['sensors'] }} {{ str('sensor')->plural($row['sensors']) }} placed</small></span>@if($row['placedSensors'] > 0)<span class="places-status is-success">Watched</span>@else<a wire:navigate class="setup-wizard__inline" href="{{ route('admin.buildings.twin', ['building' => $building, 'room' => $row['room']->id]) }}">Place sensor</a>@endif</li>
                        @empty
                            <li class="is-empty">Add rooms first.</li>
                        @endforelse
                    </ul>
                    @if($canAddSensors)<div class="setup-wizard__actions"><a wire:navigate class="apple-secondary-button" href="{{ route('admin.buildings.twin', $building) }}"><i data-lucide="radio-tower"></i>Add sensors on the building page</a></div>@endif
                    @break
                @case('equipment')
                    <h2>Add equipment <small>optional</small></h2>
                    <p>Add valuable or dangerous items so an alert can say what is at risk. Open a room, take a photo, then click where the item goes.</p>
                    <ul class="setup-wizard__list">
                        @forelse($setup['roomList'] as $row)
                            <li><span><strong>{{ $row['room']->name }}</strong><small>{{ $row['equipment'] }} {{ str('item')->plural($row['equipment']) }}</small></span>@if($canAddEquipment && isset($roomLinks[$row['room']->id]))<a wire:navigate class="setup-wizard__inline" href="{{ $roomLinks[$row['room']->id] }}">Add equipment</a>@elseif(! $row['mapped'])<span class="places-status is-warning">Mark the room first</span>@endif</li>
                        @empty
                            <li class="is-empty">Add rooms first.</li>
                        @endforelse
                    </ul>
                    @break
                @case('assembly')
                    <h2>Name the assembly point</h2>
                    <p>Where people gather after leaving the building. A fire alert starts a roll call there and people check in with the QR poster.</p>
                    <ul class="setup-wizard__list"><li><span><strong>Assembly point</strong></span><span class="places-status {{ $setup['assemblyPoint'] ? 'is-success' : 'is-warning' }}">{{ $setup['assemblyPoint'] ?? 'Not set' }}</span></li></ul>
                    <div class="setup-wizard__actions"><a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.twin', $building) }}#assembly"><i data-lucide="map-pin"></i>Set it on the building page</a></div>
                    @break
                @case('publish')
                    <h2>Publish for staff</h2>
                    <p>Staff only see published floor plans. Check the rooms and sensors, then publish from the floor plan page.</p>
                    <ul class="setup-wizard__list">
                        <li><span><strong>Rooms on the plan</strong></span><span>{{ collect($setup['roomList'])->where('mapped', true)->count() }} of {{ $setup['rooms'] }}</span></li>
                        <li><span><strong>Rooms watched by a sensor</strong></span><span>{{ collect($setup['roomList'])->where('placedSensors', '>', 0)->count() }} of {{ $setup['rooms'] }}</span></li>
                        <li><span><strong>Equipment</strong></span><span>{{ $setup['equipment'] }} {{ str('item')->plural($setup['equipment']) }}</span></li>
                        @foreach($setup['plans'] as $plan)
                            <li><span><strong>{{ $plan->floor_label ?: $plan->name }}</strong><small>Floor plan</small></span><span class="places-status {{ $plan->isPublished() ? 'is-success' : 'is-warning' }}">{{ $plan->isPublished() ? 'Published' : 'Draft' }}</span></li>
                        @endforeach
                    </ul>
                    <div class="setup-wizard__actions"><a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.floor-plans.import', $building) }}"><i data-lucide="send"></i>Review and publish</a></div>
                    @break
            @endswitch

            <footer class="setup-wizard__footer">
                @if($previous)<a wire:navigate class="apple-secondary-button" href="{{ route('admin.buildings.setup', [$building, 'step' => $previous]) }}">Back</a>@else<span></span>@endif
                @if($next)<a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.setup', [$building, 'step' => $next]) }}">Next: {{ $setup['steps'][$next]['label'] }}</a>@else<a wire:navigate class="apple-primary-button" href="{{ route('admin.buildings.twin', $building) }}">Open building</a>@endif
            </footer>
        </section>
    </div>
</div>
@endsection
