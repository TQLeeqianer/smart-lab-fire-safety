@extends('layouts.admin', ['title' => $room->name.' 3D Twin | SafeLab Sentinel'])
@section('content')<livewire:admin.room-three-d-twin :building="$building" :room="$room" />@endsection
