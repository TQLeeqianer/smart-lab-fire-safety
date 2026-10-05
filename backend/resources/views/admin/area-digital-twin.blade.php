@php
    $replayAlertId = request()->integer('replay') ?: null;
    $drillId = $replayAlertId ? null : (request()->integer('drill') ?: null);
    $presentationMode = request()->boolean('presentation') || $replayAlertId !== null || $drillId !== null;
@endphp
@extends($presentationMode ? 'layouts.presentation' : 'layouts.admin', ['title' => $area->name.' Digital Twin | SafeLab Sentinel'])
@section('content')<livewire:admin.area-digital-twin :area="$area" :presentation-mode="$presentationMode" :replay-alert-id="$replayAlertId" :drill-id="$drillId" />@endsection
