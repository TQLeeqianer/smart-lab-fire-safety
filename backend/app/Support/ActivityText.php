<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\DutyRoster;
use App\Models\LossClaim;
use App\Models\MaintenanceTicket;
use App\Models\NotificationLog;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\SafetyDrillTask;
use App\Models\SensorHealthEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The activity log in plain words. What is stored never changes: this only decides how a row reads on the page,
 * and the CSV export still carries the raw record.
 */
class ActivityText
{
    /**
     * The groups people can pick, in the order an action is matched. `starts` are the first letters of the action;
     * whatever matches nothing is "Setup".
     */
    public const KINDS = [
        'alarms' => ['label' => 'Fire alerts', 'icon' => 'flame', 'starts' => ['alert.', 'claim.', 'telegram.button_', 'telegram.action_', 'telegram.closing_', 'hot_work.', 'demo.']],
        'roll-call' => ['label' => 'Roll call', 'icon' => 'users-round', 'starts' => ['roll_call.', 'emergency.']],
        'telegram' => ['label' => 'Telegram and calls', 'icon' => 'send', 'starts' => ['telegram.', 'call.', 'notification.', 'notification_recipient.']],
        'classes' => ['label' => 'Classes and duty', 'icon' => 'calendar-days', 'starts' => ['class.', 'roster.', 'handover.', 'safety_drill.']],
        'sensors' => ['label' => 'Sensors', 'icon' => 'radio-tower', 'starts' => ['sensor_node.', 'maintenance_ticket.', 'fire_equipment.']],
        'accounts' => ['label' => 'Sign-in and accounts', 'icon' => 'log-in', 'starts' => ['auth.', 'password.', 'sessions.', 'profile.', 'user.', 'role.', 'invitation.', 'account.', 'access_request.']],
        'setup' => ['label' => 'Setup', 'icon' => 'settings-2', 'starts' => []],
    ];

    public const TITLES = [
        'alert.created' => 'Fire alert started',
        'alert.acknowledged' => 'Someone is responding',
        'alert.escalated' => 'Alert sent again',
        'alert.resolved' => 'Alert resolved',
        'alert.false_alarm' => 'Closed as a false alarm',
        'alert.cleared' => 'Early warning cleared',
        'alert.remarks_updated' => 'Alert note changed',
        'alert.brigade_called' => 'Fire brigade contact called',
        'claim.started' => 'Loss claim started',
        'claim.details' => 'Loss claim filled in',
        'claim.sent' => 'Loss claim sent to the insurer',
        'claim.paid' => 'Loss claim paid',
        'demo.started' => 'Practice fire started',
        'demo.alert_created' => 'Practice alert started',
        'demo.simulation_run' => 'Practice readings sent',
        'demo.data_cleared' => 'Practice data cleared',
        'hot_work.issued' => 'Hot work permit given',
        'hot_work.finished' => 'Hot work finished',
        'hot_work.cancelled' => 'Hot work cancelled',
        'hot_work.signed_off' => 'Hot work checked and closed',
        'roll_call.started' => 'Roll call started',
        'roll_call.ended' => 'Roll call ended',
        'roll_call.moved_to_backup' => 'Assembly point changed',
        'roll_call.moved_back' => 'Assembly point changed back',
        'emergency.safe' => 'Pressed I am safe',
        'emergency.help_requested' => 'Pressed I need help',
        'emergency.help_cancelled' => 'Took back I need help',
        'emergency.help_escalated' => 'Still waiting for help',
        'emergency.confirmed' => 'Seen safe by the lecturer',
        'emergency.unconfirmed' => 'Roll call tick removed',
        'telegram.assistant_reply' => 'Asked the Telegram assistant',
        'call.assistant_reply' => 'Asked the voice assistant',
        'telegram.button_responding' => 'Someone is responding',
        'telegram.button_closed' => 'Alert closed from Telegram',
        'telegram.action_denied' => 'Telegram request refused',
        'telegram.action_confirmation_requested' => 'Telegram asked to confirm',
        'telegram.action_confirmed' => 'Confirmed on Telegram',
        'telegram.closing_record' => 'Closing note drafted',
        'telegram.weekly_report_sent' => 'Weekly report sent',
        'notification.retried' => 'Message sent again',
        'notification_recipient.created' => 'Alert contact added',
        'notification_recipient.updated' => 'Alert contact changed',
        'notification_recipient.deleted' => 'Alert contact removed',
        'notification_recipient.tested' => 'Test message sent',
        'notification_recipient.test_failed' => 'Test message failed',
        'class.created' => 'Class added',
        'class.updated' => 'Class changed',
        'class.deleted' => 'Class removed',
        'class.here' => 'Lecturer is here',
        'class.leave' => 'Lecturer on leave',
        'class.leave_cancelled' => 'Leave cancelled',
        'class.covered' => 'Class covered by another lecturer',
        'class.moved' => 'Class moved',
        'class.move_undone' => 'Class moved back',
        'class.timetable_imported' => 'Timetable uploaded',
        'roster.created' => 'Duty shift added',
        'roster.updated' => 'Duty shift changed',
        'roster.cancelled' => 'Duty shift cancelled',
        'roster.clock_in' => 'Started duty',
        'roster.clock_out' => 'Finished duty',
        'roster.substitute_assigned' => 'Duty handed to someone else',
        'roster.absence_escalated' => 'Did not start duty',
        'handover.created' => 'Shift handover prepared',
        'handover.notes' => 'Handover note written',
        'safety_drill.created' => 'Drill planned',
        'safety_drill.ready' => 'Drill ready',
        'safety_drill.started' => 'Drill started',
        'safety_drill.completed' => 'Drill finished',
        'safety_drill.cancelled' => 'Drill cancelled',
        'safety_drill.alert_created' => 'Drill alert started',
        'safety_drill.task_assigned' => 'Drill task given',
        'safety_drill.task_transitioned' => 'Drill task updated',
        'sensor_node.created' => 'Sensor added',
        'sensor_node.updated' => 'Sensor changed',
        'sensor_node.deactivated' => 'Sensor switched off',
        'sensor_node.deleted' => 'Sensor removed',
        'sensor_node.restored' => 'Sensor brought back',
        'sensor_node.offline' => 'Sensor stopped sending',
        'sensor_node.health_changed' => 'Sensor connection changed',
        'sensor_node.device_key_rotated' => 'Sensor key replaced',
        'sensor_node.thresholds_changed' => 'Alarm limits changed',
        'sensor_node.thresholds_updated' => 'Alarm limits changed',
        'maintenance_ticket.created' => 'Repair job opened',
        'maintenance_ticket.updated' => 'Repair job changed',
        'maintenance_ticket.resolved' => 'Repair job closed',
        'maintenance_ticket.deleted' => 'Repair job removed',
        'fire_equipment.checked' => 'Fire equipment checked',
        'auth.admin_login' => 'Signed in',
        'auth.admin_logout' => 'Signed out',
        'auth.mobile_login' => 'Signed in on the phone app',
        'auth.mobile_logout' => 'Signed out of the phone app',
        'auth.login_failed' => 'Sign-in failed',
        'auth.login_denied' => 'Sign-in refused',
        'auth.password_reset_requested' => 'Asked to reset the password',
        'auth.password_reset_email_failed' => 'Password email not sent',
        'auth.password_reset' => 'Password reset',
        'password.changed' => 'Password changed',
        'sessions.revoked' => 'Signed out everywhere else',
        'profile.updated' => 'Profile changed',
        'user.invited' => 'Person invited',
        'user.reinvited' => 'Person invited again',
        'user.access_updated' => 'Access changed',
        'user.password_reset_link' => 'Password link made',
        'role.permissions_updated' => 'Role permissions changed',
        'invitation.accepted' => 'Invitation accepted',
        'invitation.email_sent' => 'Invitation email sent',
        'invitation.email_previewed' => 'Invitation email prepared',
        'invitation.email_failed' => 'Invitation email not sent',
        'invitation.whatsapp_sent' => 'Invitation sent on WhatsApp',
        'invitation.whatsapp_failed' => 'WhatsApp invitation not sent',
        'invitation.whatsapp_skipped' => 'WhatsApp invitation skipped',
        'account.activation_email_sent' => 'Welcome email sent',
        'account.activation_email_previewed' => 'Welcome email prepared',
        'account.activation_email_failed' => 'Welcome email not sent',
        'account.whatsapp_sent' => 'Welcome sent on WhatsApp',
        'account.whatsapp_failed' => 'WhatsApp welcome not sent',
        'account.whatsapp_skipped' => 'WhatsApp welcome skipped',
        'access_request.approved' => 'Access request approved',
        'access_request.rejected' => 'Access request refused',
        'building.created' => 'Building added',
        'building.updated' => 'Building changed',
        'building.deactivated' => 'Building hidden',
        'building.deleted' => 'Building removed',
        'building.restored' => 'Building brought back',
        'room.created' => 'Lab added',
        'room.updated' => 'Lab changed',
        'room.deactivated' => 'Lab hidden',
        'room.deleted' => 'Lab removed',
        'asset.created' => 'Equipment added',
        'asset.updated' => 'Equipment changed',
        'asset.deleted' => 'Equipment removed',
        'asset.restored' => 'Equipment brought back',
        'asset_type.created' => 'Equipment type added',
        'asset_type.updated' => 'Equipment type changed',
        'asset_type.deleted' => 'Equipment type removed',
        'floor_plan.created' => 'Floor plan added',
        'floor_plan.updated' => 'Floor plan changed',
        'floor_plan.deleted' => 'Floor plan removed',
        'floor_plan.image_uploaded' => 'Floor plan picture uploaded',
        'floor_plan.image_replaced' => 'Floor plan picture replaced',
        'floor_plan.status_changed' => 'Floor plan status changed',
        'floor_plan_zone.created' => 'Area added on the plan',
        'floor_plan_zone.updated' => 'Area changed on the plan',
        'floor_plan_zone.deleted' => 'Area removed from the plan',
        'digital_twin.zone_created' => 'Area added on the plan',
        'digital_twin.zone_updated' => 'Area changed on the plan',
        'digital_twin.zone_deleted' => 'Area removed from the plan',
        'digital_twin.plan_saved' => 'Floor plan saved',
        'digital_twin.plan_published' => 'Floor plan published',
        'digital_twin.floor_plan_imported' => 'Floor plan uploaded',
        'digital_twin.floor_plan_image_replaced' => 'Floor plan picture replaced',
        'digital_twin.room_boundaries_confirmed' => 'Rooms marked on the plan',
        'digital_twin.sensor_positioned' => 'Sensor placed on the plan',
        'digital_twin.asset_positioned' => 'Equipment placed on the plan',
        'digital_twin.feature_placed' => 'Door or exit placed',
        'digital_twin.feature_removed' => 'Door or exit removed',
        'scheduled_report.created' => 'Automatic report added',
        'scheduled_report.updated' => 'Automatic report changed',
        'scheduled_report.deleted' => 'Automatic report removed',
        'settings.sensor_thresholds_updated' => 'Alarm limits changed',
        'settings.safety_drill_training_profile_updated' => 'Drill settings changed',
        'settings.telegram_bot_updated' => 'Telegram settings changed',
        'settings.telegram_connection_tested' => 'Telegram connection tested',
        'settings.telegram_webhook_registered' => 'Telegram connected',
        'settings.telegram_webhook_secret_rotated' => 'Telegram security key replaced',
        'system_check.ignored' => 'System check skipped',
        'system_check.counted_again' => 'System check turned back on',
        'audit.exported' => 'Activity log exported',
    ];

    public static function title(string $action): string
    {
        return self::TITLES[$action] ?? Str::ucfirst(str_replace(['.', '_'], ' ', $action));
    }

    public static function kind(string $action): string
    {
        foreach (self::KINDS as $kind => $group) {
            if (Str::startsWith($action, $group['starts'])) {
                return $kind;
            }
        }

        return 'setup';
    }

    /** Keeps the rows of one kind; the groups before it have first claim, as in kind(). */
    public static function onlyKind(Builder $query, string $kind): Builder
    {
        $earlier = [];
        foreach (self::KINDS as $name => $group) {
            if ($name === $kind) {
                break;
            }
            $earlier = [...$earlier, ...$group['starts']];
        }
        $like = fn (string $start) => str_replace('_', '!_', $start).'%';
        foreach ($earlier as $start) {
            $query->whereRaw("action not like ? escape '!'", [$like($start)]);
        }
        $starts = self::KINDS[$kind]['starts'] ?? [];

        return $starts === [] ? $query : $query->where(function (Builder $any) use ($starts, $like): void {
            foreach ($starts as $start) {
                $any->orWhereRaw("action like ? escape '!'", [$like($start)]);
            }
        });
    }

    /**
     * Rows ready for the page. The same thing done again and again in a row becomes one line with a count.
     *
     * @param  Collection<int, ActivityLog>  $logs  newest first
     * @return Collection<int, array{log: ActivityLog, title: string, text: ?string, who: string, kind: string, icon: string, tone: string, times: int}>
     */
    public static function rows(Collection $logs): Collection
    {
        $subjects = self::subjects($logs);
        $areas = Area::query()->whereIn('id', $logs->map(fn ($log) => $log->metadata['area_id'] ?? null)->filter()->unique())->get()->keyBy('id');
        $rows = [];
        foreach ($logs as $log) {
            $subject = $subjects[$log->subject_type.'#'.$log->subject_id] ?? null;
            $kind = self::kind($log->action);
            $row = [
                'log' => $log,
                'title' => self::titleFor($log, $subject),
                'text' => self::text($log, $subject, $areas) ?: null,
                'who' => self::who($log, $subject),
                'kind' => $kind,
                'icon' => self::KINDS[$kind]['icon'],
                'tone' => self::tone($log->action, $subject),
                'times' => 1,
            ];
            $last = array_key_last($rows);
            if ($last !== null && [$rows[$last]['title'], $rows[$last]['text'], $rows[$last]['who']] === [$row['title'], $row['text'], $row['who']]
                && $rows[$last]['log']->created_at?->local()->isSameDay($log->created_at?->local())) {
                $rows[$last]['times']++;
            } else {
                $rows[] = $row;
            }
        }

        return collect($rows);
    }

    private static function titleFor(ActivityLog $log, ?Model $subject): string
    {
        if ($log->action === 'alert.created' && $subject instanceof AlertEvent && $subject->alert_type === 'Sensor Offline') {
            return 'Sensor alert started';
        }
        if ($log->action === 'sensor_node.health_changed' && $subject instanceof SensorHealthEvent) {
            return $subject->to_status === 'Online' ? 'Sensor is back online' : 'Sensor went offline';
        }
        if ($log->action === 'fire_equipment.checked' && array_key_exists('passed', $log->metadata ?? [])) {
            return $log->metadata['passed'] ? 'Fire equipment passed its check' : 'Fire equipment failed its check';
        }

        return self::title($log->action);
    }

    private static function text(ActivityLog $log, ?Model $subject, Collection $areas): string
    {
        $data = $log->metadata ?? [];
        $name = self::name($subject, $data);
        $note = trim((string) self::word($data['remarks'] ?? null));
        $date = fn (string $key) => isset($data[$key]) ? rescue(fn () => now()->parse($data[$key])->format('D j M'), (string) self::word($data[$key]), false) : '';
        $count = fn (string $key, string $word) => ($data[$key] ?? 0).' '.Str::plural($word, (int) ($data[$key] ?? 0));

        return match ($log->action) {
            'alert.escalated' => self::sentence($name, isset($data['reason'])
                ? 'Nobody pressed I’m responding within 2 minutes, so SafeLab told the team again.'
                : 'The readings became more serious, so SafeLab raised the alert.'),
            'alert.resolved', 'alert.false_alarm', 'alert.acknowledged', 'alert.remarks_updated' => self::sentence($name, $note !== '' ? "Note: “{$note}”" : ''),
            'alert.cleared' => self::sentence($name, 'The readings went back to normal.'),
            'alert.brigade_called' => self::sentence($name, 'Called: '.self::word($data['to'] ?? 'fire brigade contact').'.'),
            'telegram.button_responding' => self::sentence($name, 'Pressed I’m responding on Telegram.'),
            'telegram.button_closed' => self::sentence($name, isset($data['outcome']) ? 'Closed as: '.Str::lower((string) self::word($data['outcome'])).'.' : ''),
            'telegram.action_denied' => 'This Telegram account is not allowed to do that.',
            'telegram.closing_record' => self::sentence($name, 'The assistant wrote a note for a person to check.'),
            'sensor_node.offline' => self::sentence($name, 'No signal from the sensor, so SafeLab raised an alert.'),
            'sensor_node.health_changed' => $name,
            'roll_call.started' => $subject instanceof RollCall && $subject->alert_event_id ? 'Started by itself when the fire alert began.' : 'Everyone is asked to answer on their phone.',
            'roll_call.ended' => ($data['safe'] ?? 0).' safe, '.($data['need_help'] ?? 0).' still marked as needing help.',
            'roll_call.moved_to_backup', 'roll_call.moved_back' => isset($data['to']) ? 'Go to '.self::word($data['to']).'.' : '',
            'emergency.safe' => match ($data['verified_by'] ?? null) {
                'assembly' => 'The phone was at the assembly point.',
                'lecturer' => 'Already seen by the lecturer.',
                'demo' => 'At the assembly point (demo).',
                default => 'Answered on the phone.',
            },
            'emergency.help_requested' => isset($data['room']) ? 'In '.self::word($data['room']).'. The safety team was told at once.' : 'The safety team was told at once.',
            'emergency.help_cancelled' => 'Pressed by mistake, or fine now.',
            'emergency.help_escalated' => ($name !== '' ? "{$name} did not answer the questions" : 'No answer to the questions').', so SafeLab told the team again.',
            'emergency.confirmed', 'emergency.unconfirmed' => (string) self::word($data['person'] ?? $name),
            'telegram.assistant_reply', 'call.assistant_reply' => self::conversation($data),
            'telegram.action_confirmed', 'telegram.action_confirmation_requested' => $name,
            'claim.started' => self::sentence(self::word($data['room'] ?? null) ?? '', isset($data['alert_id']) ? 'For the fire in alert #'.$data['alert_id'].'.' : ''),
            'claim.paid' => isset($data['amount']) ? 'RM '.number_format((float) $data['amount'], 2).' received.' : '',
            'class.created', 'class.updated' => self::sentence($name, isset($data['students']) ? $count('students', 'student').'.' : ''),
            'class.leave', 'class.leave_cancelled' => trim("{$name} · ".$date('date'), ' ·'),
            'class.covered' => self::sentence(trim("{$name} · ".$date('date'), ' ·'), isset($data['substitute']) ? 'Covered by '.self::word($data['substitute']).'.' : ''),
            'class.moved' => trim("{$name} · ".$date('from').' to '.$date('to').' '.self::word($data['starts_at'] ?? ''), ' ·'),
            'class.timetable_imported' => $count('created', 'new class').', '.($data['updated'] ?? 0).' updated'.(($data['problems'] ?? 0) ? ', '.$count('problems', 'problem').' to fix' : '').'.',
            'sensor_node.thresholds_changed', 'sensor_node.thresholds_updated' => self::sentence($name, self::limits($data['after'] ?? [])),
            'maintenance_ticket.created', 'maintenance_ticket.resolved' => self::sentence($name, isset($data['reason']) ? self::word($data['reason']).'.' : ''),
            'auth.login_failed', 'auth.login_denied' => isset($data['email']) ? 'Tried with '.self::word($data['email']).'.' : '',
            'auth.admin_login' => 'On the website.',
            'auth.admin_logout', 'auth.mobile_login', 'auth.mobile_logout', 'auth.password_reset', 'auth.password_reset_requested', 'password.changed', 'sessions.revoked', 'audit.exported' => '',
            'profile.updated' => isset($data['fields']) ? 'Changed: '.collect($data['fields'])->map(fn ($field) => str_replace('_', ' ', (string) self::word($field)))->join(', ').'.' : '',
            'settings.telegram_connection_tested' => array_key_exists('success', $data) ? ($data['success'] ? 'It works.' : 'It did not work.') : '',
            'settings.telegram_bot_updated', 'settings.telegram_webhook_registered', 'settings.telegram_webhook_secret_rotated', 'settings.sensor_thresholds_updated', 'settings.safety_drill_training_profile_updated' => 'In Settings.',
            'system_check.ignored' => (string) self::word($data['title'] ?? ''),
            'demo.data_cleared' => $count('alert_count', 'alert').' and '.$count('reading_count', 'reading').' removed.',
            'floor_plan.status_changed' => self::sentence($name, isset($data['after']['status']) ? 'Now '.Str::lower((string) self::word($data['after']['status'])).'.' : ''),
            'digital_twin.room_boundaries_confirmed' => self::sentence($name, isset($data['room_ids']) ? count($data['room_ids']).' '.Str::plural('room', count($data['room_ids'])).'.' : ''),
            default => self::withRoom($name, $areas->get($data['area_id'] ?? null)),
        };
    }

    private static function who(ActivityLog $log, ?Model $subject): string
    {
        return $log->user?->full_name ?? $log->user?->name ?? match (true) {
            in_array($log->action, ['auth.login_failed', 'auth.login_denied'], true) => 'Not signed in',
            in_array($log->action, ['emergency.safe', 'emergency.help_requested', 'emergency.help_cancelled'], true) && $subject instanceof RollCallCheckIn => $subject->name ?: 'Someone at the door',
            $log->action === 'telegram.assistant_reply' => 'Someone on Telegram',
            $log->action === 'call.assistant_reply' => 'Caller',
            default => 'SafeLab (automatic)',
        };
    }

    private static function tone(string $action, ?Model $subject): string
    {
        return match (true) {
            $action === 'sensor_node.health_changed' && $subject instanceof SensorHealthEvent => $subject->to_status === 'Online' ? 'good' : 'warn',
            in_array($action, ['alert.created', 'alert.escalated', 'emergency.help_requested', 'emergency.help_escalated'], true) => 'bad',
            in_array($action, ['sensor_node.offline', 'auth.login_failed', 'auth.login_denied', 'roster.absence_escalated'], true) || Str::endsWith($action, '_failed') => 'warn',
            in_array($action, ['alert.resolved', 'alert.false_alarm', 'alert.cleared', 'telegram.button_closed', 'emergency.safe', 'emergency.confirmed', 'roll_call.ended', 'maintenance_ticket.resolved', 'claim.paid'], true) => 'good',
            default => 'plain',
        };
    }

    private static function name(?Model $subject, array $data): string
    {
        return trim((string) match (true) {
            $subject instanceof AlertEvent => self::alertName($subject),
            $subject instanceof LossClaim => self::room($subject->room),
            $subject instanceof SensorHealthEvent => $subject->node?->node_code,
            $subject instanceof MaintenanceTicket => $subject->title,
            $subject instanceof Asset => $subject->asset_name,
            $subject instanceof NotificationLog => 'To '.($subject->user?->full_name ?? 'the alert group').'.',
            $subject instanceof DutyRoster => trim(($subject->user?->full_name ?? '').' · '.$subject->shift_date?->format('D j M').' '.substr((string) $subject->start_time, 0, 5).' to '.substr((string) $subject->end_time, 0, 5), ' ·'),
            $subject instanceof SafetyDrillTask => $subject->title,
            $subject instanceof User => $subject->full_name ?? $subject->name,
            default => collect(['node_code', 'full_name', 'asset_name', 'display_name', 'role_name', 'name', 'title', 'reference'])
                ->map(fn ($key) => $subject?->getAttribute($key) ?? self::word($data[$key] ?? $data['after'][$key] ?? $data['before'][$key] ?? null))->filter()->first(),
        });
    }

    private static function alertName(AlertEvent $alert): string
    {
        $what = ['Flame Detected' => 'Flame', 'High Smoke Level' => 'Smoke', 'High Temperature' => 'High temperature', 'Rapid Temperature Rise' => 'Fast temperature rise', 'Smoke Rising' => 'Smoke rising', 'Sensor Offline' => 'Sensor offline'][$alert->alert_type] ?? $alert->alert_type;
        $where = self::room($alert->sensorNode?->area) ?: $alert->sensorNode?->location;

        return $what.($where ? " in {$where}" : '').' (alert #'.$alert->id.')';
    }

    private static function room(?Area $room): string
    {
        return $room ? trim(Str::startsWith((string) $room->name, (string) $room->room_code) ? $room->name : $room->room_code.' '.$room->name) : '';
    }

    private static function withRoom(string $name, ?Area $room): string
    {
        $where = self::room($room);

        return $where === '' || $where === $name ? $name : ($name === '' ? $where : "{$name} in {$where}");
    }

    private static function conversation(array $data): string
    {
        $question = trim((string) self::word($data['question'] ?? ''));
        // The reply was written for Telegram: its line breaks and bold marks mean nothing here.
        $reply = Str::squish(strip_tags(str_replace(['**', '\n'], ['', ' '], (string) self::word($data['reply'] ?? ''))));

        return trim(($question !== '' ? "“{$question}” " : '').($reply !== '' ? 'Answer: '.Str::limit($reply, 220) : ''));
    }

    private static function limits(mixed $after): string
    {
        $after = is_array($after) ? $after : [];
        $temperature = $after['temperature'] ?? $after['temperature_threshold'] ?? null;
        $smoke = $after['smoke'] ?? $after['smoke_threshold'] ?? null;

        return match (true) {
            ($after['use_global_thresholds'] ?? false) === true => 'Uses the same limits as every other sensor.',
            $temperature !== null || $smoke !== null => 'Now '.collect([$temperature !== null ? self::word($temperature).' °C' : null, $smoke !== null ? 'smoke '.self::word($smoke) : null])->filter()->join(', ').'.',
            default => '',
        };
    }

    private static function sentence(string $what, string $more): string
    {
        $what = trim($what);

        return trim(($what === '' ? '' : rtrim($what, '.').'. ').$more);
    }

    /** Old rows can hold anything; only a single value is ever printed. */
    private static function word(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /** @return array<string, Model> what each row is about, when it still exists */
    private static function subjects(Collection $logs): array
    {
        $found = [];
        foreach ($logs->groupBy('subject_type') as $type => $group) {
            $class = Relation::getMorphedModel($type) ?? $type;
            if (! is_string($class) || ! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }
            $models = $class::query()->withoutGlobalScopes()->whereKey($group->pluck('subject_id')->unique()->all())->get();
            $models->loadMissing(match ($class) {
                AlertEvent::class => ['sensorNode.area'],
                LossClaim::class => ['room'],
                SensorHealthEvent::class => ['node'],
                NotificationLog::class, DutyRoster::class => ['user'],
                default => [],
            });
            foreach ($models as $model) {
                $found[$type.'#'.$model->getKey()] = $model;
            }
        }

        return $found;
    }
}
