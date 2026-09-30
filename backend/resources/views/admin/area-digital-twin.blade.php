@php($presentationMode = request()->boolean('presentation'))
@extends($presentationMode ? 'layouts.presentation' : 'layouts.admin', ['title' => $area->name.' Digital Twin | SafeLab Sentinel'])
@section('content')<livewire:admin.area-digital-twin :area="$area" :presentation-mode="$presentationMode" />@endsection
