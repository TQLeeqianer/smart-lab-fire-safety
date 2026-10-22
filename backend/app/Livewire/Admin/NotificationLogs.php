<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\NotificationLog;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\TelegramNotificationService;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class NotificationLogs extends Component
{
    /** Log views that also open as their own page, and the sidebar entry each sits under. */
    public const PAGES = [
        'notifications' => ['title' => 'Sent messages', 'subtitle' => 'Every Telegram alert that was sent, and whether it arrived.', 'item' => 'Notifications'],
        'sensor-health' => ['title' => 'Sensor health', 'subtitle' => 'When each sensor went offline or came back, with the readings recorded before a failure.', 'item' => 'Reports'],
        'audit' => ['title' => 'Activity log', 'subtitle' => 'Who did what in the system, for accountability.', 'item' => null],
    ];

    #[Url(except: 'notifications')]
    public string $logView = 'notifications';

    /** Set when the component is its own page; the log view is then fixed. */
    public ?string $page = null;

    public string $search = '';

    public string $status = 'All';

    public string $auditAction = 'All';

    public string $auditSubject = 'All';

    public string $auditStartDate = '';

    public string $auditEndDate = '';

    public string $appliedAuditStartDate = '';

    public string $appliedAuditEndDate = '';

    public string $healthNodeId = 'All';

    public function mount(?string $page = null): void
    {
        if ($page !== null && isset(self::PAGES[$page])) {
            $this->page = $page;
            $this->logView = $page;
        }
    }

    public function updatingLogView(): void
    {
        abort_if($this->page !== null, 403);
    }

    public function retry(int $id, TelegramNotificationService $telegram, ActivityLogger $activityLogger): void
    {
        $log = NotificationLog::query()->findOrFail($id);
        $wasFailed = $log->message_status === 'failed';
        $result = $telegram->retry($log);
        if (! $wasFailed || $result->message_status !== 'pending') {
            // Only a real re-queue is audited; anything else is explained instead.
            $this->addError('retry', $wasFailed ? ($result->last_error ?: 'This notification could not be queued again.') : 'This notification was already resent or delivered.');

            return;
        }
        $activityLogger->record('notification.retried', $log, ['notification_id' => $log->id]);
    }

    public function applyAuditFilters(): void
    {
        $this->validate([
            'auditStartDate' => ['nullable', 'date'],
            'auditEndDate' => ['nullable', 'date', 'after_or_equal:auditStartDate'],
        ]);
        $this->appliedAuditStartDate = $this->auditStartDate;
        $this->appliedAuditEndDate = $this->auditEndDate;
    }

    public function resetAuditFilters(): void
    {
        $this->reset('auditAction', 'auditSubject', 'auditStartDate', 'auditEndDate', 'appliedAuditStartDate', 'appliedAuditEndDate');
        $this->auditAction = 'All';
        $this->auditSubject = 'All';
        $this->resetValidation();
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
                ->when($this->appliedAuditStartDate !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->appliedAuditStartDate))
                ->when($this->appliedAuditEndDate !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->appliedAuditEndDate))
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
