@props(['room', 'active'])
{{-- One room, three views: the 3D room is the main one; the floor map (live and replays) and the layout editor sit beside it as tabs. --}}
@php
    $user = auth()->user();
    $boundary = \App\Models\FloorPlanZone::query()
        ->where('area_id', $room->id)
        ->where('geometry_role', \App\Models\FloorPlanZone::ROLE_ROOM_BOUNDARY)
        ->whereIn('floor_plan_id', \App\Models\FloorPlan::query()->visibleTo($user)->whereNotNull('building_id')->select('id'))
        ->exists();
    $views = array_filter([
        '3d' => $boundary && $room->building_id ? ['3D room', 'box', route('admin.buildings.rooms.twin-3d', [$room->building_id, $room])] : null,
        'map' => ['Floor map & replays', 'map', route('admin.areas.twin', $room)],
        'layout' => $user?->hasPermission('settings.manage') ? ['Edit layout', 'pencil', route('admin.areas.twin.builder', $room)] : null,
    ]);
@endphp
<nav class="room-views" aria-label="{{ $room->name }} views" data-room-views>
    @foreach($views as $key => [$label, $icon, $url])
        <a wire:navigate href="{{ $url }}" @class(['is-active' => $active === $key]) @if($active === $key) aria-current="page" @endif><i data-lucide="{{ $icon }}"></i>{{ $label }}</a>
    @endforeach
</nav>
