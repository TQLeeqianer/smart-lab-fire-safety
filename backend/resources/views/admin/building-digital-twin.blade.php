@extends('layouts.admin', ['title' => $building->name.' Building Digital Twin | SafeLab Sentinel'])
@section('content')<livewire:admin.building-digital-twin :building="$building" />@endsection
