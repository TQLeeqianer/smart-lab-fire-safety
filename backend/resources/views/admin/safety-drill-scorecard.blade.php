@extends('layouts.admin', ['title' => $drill->reference.' Scorecard | SafeLab Sentinel'])
@section('content')<livewire:admin.safety-drill-scorecard :drill="$drill" />@endsection
