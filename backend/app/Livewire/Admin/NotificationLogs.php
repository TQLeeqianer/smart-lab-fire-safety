<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\NotificationLog;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Services\ActivityLogger;
use App\Services\TelegramNotificationService;
use App\Support\ActivityText;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class NotificationLogs extends Component
{
    /** Log views that also open as their own page, and the sidebar entry each sits under. */
    public const PAGES = [
        'notifications' => ['title' => 'Sent messages', 'subtitle' => 'Every Telegram alert that was sent, and whether it arrived.', 'item' => 'Notifications'],
        'sensor-health' => ['title' => 'Sensor health', 'subtitle' => 'When each sensor went offline or came back, with the readings recorded before a failure.', 'item' => 'Reports'],
        'audit' => ['title' => 'Activity log', 'subtitle' => 'Who did what, and when. Newest first.', 'item' => null],
    ];

    #[Url(except: 'notifications')]
    public string $logView = 'notifications';

    /** Set when the component is its own page; the log view is then fixed. */
    public ?string $page = null;

    public string $search = '';

    public string $status = 'All';

    /** One of ActivityText::KINDS, or All. */
    public string $auditKind = 'All';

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
        $this->reset('auditKind', 'auditStartDate', 'auditEndDate', 'appliedAuditStartDate', 'appliedAuditEndDate');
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
            'activityDays' => $this->logView === 'audit' ? $this->activityDays() : collect(),
            'healthEvents' => SensorHealthEvent::query()->with('node')
                ->when($this->healthNodeId !== 'All', fn ($query) => $query->where('node_id', $this->healthNodeId))
                ->latest('observed_at')->limit(200)->get(),
            'healthNodes' => SensorNode::query()->orderBy('node_code')->get(['id', 'node_code']),
        ]);
    }

    /** @return Collection<string, Collection> the rows in plain words, under the day they happened */
    private function activityDays(): Collection
    {
        $logs = ActivityLog::query()->with('user')
            ->when(isset(ActivityText::KINDS[$this->auditKind]), fn ($query) => ActivityText::onlyKind($query, $this->auditKind))
            ->when($this->appliedAuditStartDate !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->appliedAuditStartDate))
            ->when($this->appliedAuditEndDate !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->appliedAuditEndDate))
            ->latest('created_at')->latest('id')->limit(100)->get();

        return ActivityText::rows($logs)->groupBy(function (array $row): string {
            $day = $row['log']->created_at?->local();

            return match (true) {
                $day === null => 'Date not recorded',
                $day->isToday() => 'Today, '.$day->format('j F Y'),
                $day->isYesterday() => 'Yesterday, '.$day->format('j F Y'),
                default => $day->format('l, j F Y'),
            };
        });
    }
}
