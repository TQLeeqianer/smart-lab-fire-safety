@extends('layouts.presentation', ['title' => $room->name.' · 3D'])

@section('content')
<div class="room-3d room-3d--mobile @if($embedded) room-3d--embedded @endif" data-room-three-d-root data-room-three-d-placing="false" data-room-three-d-exit-url="" data-room-three-d-sensor-url="">
    <script type="application/json" data-room-three-d-scene>@json($scene, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
    @unless($embedded)
    <header class="room-3d-mobile__header">
        <p>{{ $room->room_code ?: $room->code }} &middot; {{ $room->buildingName() }}</p>
        <h1>{{ $room->name }}</h1>
    </header>
    @endunless
    <nav class="room-3d__modes" role="tablist" aria-label="3D room mode"><button type="button" role="tab" aria-selected="true" data-room-three-d-mode="live">Live</button><button type="button" role="tab" aria-selected="false" data-room-three-d-mode="assets">Equipment</button><button type="button" role="tab" aria-selected="false" data-room-three-d-mode="risk">Risk</button></nav>
    <div class="room-3d__workspace">
        <section class="room-3d__stage">
            <canvas data-room-three-d-canvas></canvas>
            <nav class="room-3d__views" data-room-three-d-views aria-label="Camera view"><button type="button" data-room-three-d-view="overview" aria-pressed="true"><i data-lucide="box"></i>Overview</button><button type="button" data-room-three-d-view="top" aria-pressed="false"><i data-lucide="map"></i>Top</button></nav>
            <p class="room-3d__controls-hint">Drag to turn &middot; Pinch to zoom</p>
            <div class="room-3d__timeline" data-room-three-d-timeline hidden><button type="button" class="room-3d__play" data-room-three-d-play aria-label="Play the fire spread"><i data-lucide="play"></i><i data-lucide="pause"></i></button><span>Fire spread</span><nav role="tablist" aria-label="Fire spread over time"><button type="button" role="tab" aria-selected="true" data-room-three-d-time="0">Now</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="30">30 s</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="60">1 min</button><button type="button" role="tab" aria-selected="false" data-room-three-d-time="180">3 min</button></nav><output data-room-three-d-clock>0:00</output></div>
            <div class="room-3d__loading" data-room-three-d-loading><span></span><strong>Building the 3D room</strong><small>Walls, equipment and sensors</small></div>
            <div data-room-three-d-fallback hidden><strong>3D is not available on this phone</strong><p>Use the map in the app instead.</p></div>
        </section>
        <aside class="room-3d-mobile__inspector" data-room-three-d-inspector>@if(count($scene['assets']) + count($scene['sensors']) === 0)<div data-room-three-d-empty><strong>Nothing placed in this room yet</strong><p>Sensors and equipment appear here once they are placed on the floor plan.</p></div>@else<strong>{{ count($scene['assets']) }} equipment &middot; {{ count($scene['sensors']) }} sensors</strong><p>Tap an item in the room to see its state.</p>@endif</aside>
    </div>
</div>
@endsection
