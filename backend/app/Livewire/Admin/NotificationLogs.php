<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\NotificationLog;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\TelegramNotificationService;
use Illuminate\View\View;
use Livewire\Component;

class NotificationLogs extends Component
{
    public string $logView = 'notifications';

    public string $search = '';

    public string $status = 'All';

    public string $auditAction = 'All';

    public string $auditSubject = 'All';

    public string $auditStartDate = '';

    public string $auditEndDate = '';

    public string $healthNodeId = 'All';

    public function retry(int $id, TelegramNotificationService $telegram, ActivityLogger $activityLogger): void
    {
        $log = NotificationLog::query()->findOrFail($id);
        $telegram->retry($log);
        $activityLogger->record('notification.retried', $log, ['notification_id' => $log->id]);
    }

    public function render(): View
    {
        return view('livewire.admin.notification-logs', [
            'logs' => NotificationLog::query()
                ->with(['alert.sensorNode', 'user'])
                ->when($this->status !== 'All', fn ($query) => $query->where('message_status', $this->status))
                ->when($this->search !== '', fn ($query) => $query->where(function ($logs): void {
                    $logs->where('telegram_chat_id', 'like', "%{$this->search}%")
                        ->orWhereHas('user', fn ($users) => $users->where('full_name', 'like', "%{$this->search}%"));
                }))
                ->latest('sent_at')
                ->get(),
            'activityLogs' => ActivityLog::query()->with('user')
                ->when($this->auditAction !== 'All', fn ($query) => $query->where('action', $this->auditAction))
                ->when($this->auditSubject !== 'All', fn ($query) => $query->where('subject_type', $this->auditSubject))
                ->when($this->auditStartDate !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->auditStartDate))
                ->when($this->auditEndDate !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->auditEndDate))
                ->latest('created_at')->limit(100)->get(),
            'auditActions' => ActivityLog::query()->distinct()->orderBy('action')->pluck('action'),
            'auditSubjects' => ActivityLog::query()->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'healthEvents' => SensorHealthEvent::query()->with('node')
                ->when($this->healthNodeId !== 'All', fn ($query) => $query->where('node_id', $this->healthNodeId))
                ->latest('observed_at')->limit(200)->get(),
            'healthNodes' => SensorNode::query()->orderBy('node_code')->get(['id', 'node_code']),
        ]);
    }
}
