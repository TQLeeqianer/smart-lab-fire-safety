<?php

namespace App\Console\Commands;

use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Services\ActivityLogger;
use App\Services\Assistant\AssistantTools;
use App\Services\TelegramBotApi;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/** Monday morning summary of last week for the safety group. Written by code from the database, no AI. */
class SendWeeklyTelegramReport extends Command
{
    protected $signature = 'safety:weekly-telegram-report {--period=last_week : One of '.'today, yesterday, this_week, last_week, last_7_days, this_month, last_month, last_30_days} {--dry-run : Print the message instead of sending it}';

    protected $description = 'Send last week\'s alerts, response times and offline sensors to the Telegram safety group.';

    public function handle(AssistantTools $tools, TelegramBotApi $telegram, ActivityLogger $activity): int
    {
        $period = (string) $this->option('period');
        if (! in_array($period, AssistantTools::PERIODS, true)) {
            $this->error('Unknown period.');

            return self::INVALID;
        }
        $message = $this->message($tools->alertStats($period));
        if ($this->option('dry-run')) {
            $this->line($message);

            return self::SUCCESS;
        }
        $setting = TelegramBotSetting::query()->active()->latest('id')->first();
        if (! $setting?->bot_token || ! $setting->default_chat_id) {
            $this->warn('No active Telegram bot with a default chat. Nothing sent.');

            return self::SUCCESS;
        }
        $telegram->send($setting, (string) $setting->default_chat_id, $message);
        $activity->record('telegram.weekly_report_sent', $setting, ['period' => $period]);
        $this->info('Weekly report sent.');

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $stats */
    public function message(array $stats): string
    {
        $from = Carbon::parse($stats['from']);
        $to = Carbon::parse($stats['to']);
        $byType = collect($stats['by_type'])->map(fn (int $n, string $type) => "{$type} {$n}")->join(', ');
        $nodes = SensorNode::query()->where('node_status', '!=', 'Inactive');
        $lines = [
            "\u{1F4CA} SafeLab weekly safety report",
            $from->format('D j M').' - '.$to->format('D j M Y'),
            '',
            "Alerts: {$stats['alerts']}".($byType !== '' ? " ({$byType})" : ''),
            "Resolved {$stats['resolved']} · False alarm {$stats['false_alarms']} · Still open {$stats['still_open']} · Escalated {$stats['escalated']}",
            "Sensor offline alerts: {$stats['sensor_offline_alerts']}",
            'Sensors offline right now: '.(clone $nodes)->where('health_status', 'Offline')->count().' of '.$nodes->count(),
            '',
            'Time from the sensor reading (median, fastest - slowest):',
        ];
        foreach ($stats['response_seconds'] as $key => $stage) {
            if (! in_array($key, ['telegram', 'responding', 'closed'], true)) {
                continue;
            }
            $lines[] = $stage['median'] === null
                ? "• {$stage['step']}: no data"
                : "• {$stage['step']}: ".self::duration($stage['median']).' ('.self::duration($stage['fastest']).' - '.self::duration($stage['slowest']).", {$stage['alerts_measured']} alerts)";
        }
        $lines[] = '';
        $lines[] = 'Demo alerts are left out. Made from the SafeLab database by code, not by AI.';

        return implode("\n", $lines);
    }

    public static function duration(int|float $seconds): string
    {
        $seconds = (int) round($seconds);
        if ($seconds < 60) {
            return "{$seconds} s";
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60).' min'.($seconds % 60 ? ' '.($seconds % 60).' s' : '');
        }

        return intdiv($seconds, 3600).' h'.(intdiv($seconds % 3600, 60) ? ' '.intdiv($seconds % 3600, 60).' min' : '');
    }
}
