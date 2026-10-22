@extends('layouts.admin', ['title' => 'New building setup | SafeLab Sentinel'])
@section('content')
<div class="apple-collection-page setup-index">
    <header class="apple-page-header">
        <div>
            <h1>New building setup</h1>
            <p>Five short steps take a building from a floor plan to rooms that are watched and visible to staff.</p>
        </div>
    </header>
    <x-admin.section-tabs label="Places sections" :tabs="\App\Support\AdminNavigation::tabs('Places', auth()->user(), request())" />

    <ol class="setup-overview">
        <li><b>1</b><span><strong>Floor plan</strong>Upload a photo or drawing of each floor.</span></li>
        <li><b>2</b><span><strong>Mark rooms</strong>Draw each room on the plan.</span></li>
        <li><b>3</b><span><strong>Sensors</strong>Place each sensor where it is installed.</span></li>
        <li><b>4</b><span><strong>Equipment</strong>Optional: add valuable or dangerous items.</span></li>
        <li><b>5</b><span><strong>Publish</strong>Make the floor plan visible to staff.</span></li>
    </ol>

    <section class="apple-data-card setup-index__list" data-help="setup-buildings">
        <header class="apple-inventory-heading"><div><h2>Which building?</h2><p>A new building starts with its name and rooms. Add them first, then come back here.</p></div><a wire:navigate class="apple-primary-button" href="{{ route('admin.operations') }}"><i data-lucide="plus"></i>Add a new building</a></header>
        @forelse($buildings as ['building' => $building, 'progress' => $progress])
            <a wire:navigate class="setup-index__row" href="{{ route('admin.buildings.setup', $building) }}">
                <span><strong>{{ $building->name }}</strong><small>{{ $building->code }} &middot; {{ $progress['rooms'] }} {{ str('room')->plural($progress['rooms']) }}</small></span>
                <span class="places-status {{ $progress['complete'] ? 'is-success' : 'is-warning' }}">{{ $progress['complete'] ? 'Set up' : $progress['done'].' of '.$progress['total'].' done' }}</span>
                <i data-lucide="chevron-right" aria-hidden="true"></i>
            </a>
        @empty
            <p class="apple-empty-state">No buildings yet. Add a new building to start.</p>
        @endforelse
    </section>
</div>
@endsection
