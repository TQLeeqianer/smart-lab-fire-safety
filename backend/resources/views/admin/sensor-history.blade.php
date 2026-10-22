@extends('layouts.admin', ['title' => $sensorNode->node_code.' History | SafeLab Sentinel'])
@section('content')<livewire:admin.sensor-history :sensor-node="$sensorNode" />@endsection
