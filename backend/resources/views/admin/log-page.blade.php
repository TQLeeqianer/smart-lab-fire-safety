@extends('layouts.admin', ['title' => \App\Livewire\Admin\NotificationLogs::PAGES[$page]['title'].' | SafeLab Sentinel'])
@section('content')<livewire:admin.notification-logs :page="$page" />@endsection
