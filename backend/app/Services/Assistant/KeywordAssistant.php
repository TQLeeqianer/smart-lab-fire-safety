<?php

namespace App\Services\Assistant;

use App\Models\User;

/**
 * The backup brain: no AI, only keywords and fixed message templates filled from the same tools. It answers when
 * Gemini is not set up, cannot be reached, or twice writes a number it cannot back up, so the bot still gives true
 * numbers during an outage. Replies in English, Chinese or Malay, following the question.
 */
final class KeywordAssistant
{
    public function __construct(private readonly AssistantTools $tools) {}

    /** @return array{text: string, tools: list<string>, evidence: list<string>, sensors: list<string>} */
    public function answer(string $text, ?User $user): array
    {
        $lang = self::language($text);
        $t = mb_strtolower($text);
        $used = [];
        $evidence = [];
        $sensors = [];
        $call = function (string $name, array $args = []) use ($user, &$used, &$evidence, &$sensors): array {
            $result = $this->tools->run($name, $args, $user);
            $used[] = $name;
            $sensors = [...$sensors, ...AssistantTools::sensorsIn($name, $result)];
            $evidence[] = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $result;
        };

        if (preg_match('/(?:#|alert\s*#?|警报\s*#?|amaran\s*#?)(\d{1,9})/u', $t, $m)) {
            $reply = $this->alert($call('get_alert', ['alert_id' => (int) $m[1]]), $lang);
        } elseif (preg_match('/duty|roster|shift|值班|轮班|当班|bertugas|syif/u', $t)) {
            $when = match (true) {
                (bool) preg_match('/tonight|今晚|malam ini/u', $t) => 'tonight',
                (bool) preg_match('/tomorrow|明天|esok/u', $t) => 'tomorrow',
                default => 'now',
            };
            $reply = $this->duty($call('get_on_duty', ['when' => $when]), $lang);
        } elseif (preg_match('/temp|smoke|reading|humid|\bhot\b|heat|温度|烟|读数|湿度|几度|热|suhu|asap|bacaan|kelembapan|panas|picture|photo|image|chart|graph|图|照片|gambar|graf/u', $t)) {
            $result = $call('get_room_readings', ['room' => $text]);
            if (! ($result['match'] ?? false)) {
                $result = $call('get_room_readings', ['room' => '']);
            }
            $reply = $this->readings($result, $lang);
        } elseif ($period = self::period($t)) {
            $reply = $this->stats($call('get_alert_stats', ['period' => $period]), $lang);
        } elseif (preg_match('/status|alert|open|safe|fire|情况|状况|警报|安全|火|amaran|selamat|kebakaran|keadaan/u', $t)) {
            $reply = $this->status($call('get_safety_status'), $lang);
        } else {
            $reply = self::say($lang, 'help');
        }
        if (preg_match('/safe|安全|selamat/u', $t)) {
            $reply .= "\n\n".self::say($lang, 'not_safe_call');
        }

        return ['text' => $reply, 'tools' => $used, 'evidence' => $evidence, 'sensors' => array_values(array_unique($sensors))];
    }

    public static function language(string $text): string
    {
        if (preg_match('/\p{Han}/u', $text)) {
            return 'zh';
        }

        return preg_match('/\b(apa|berapa|siapa|bila|bertugas|amaran|suhu|asap|minggu|bulan|hari ini|sekarang|bilik|makmal|ada|tak|tidak|boleh|selamat|keadaan)\b/iu', $text) ? 'ms' : 'en';
    }

    public static function say(string $lang, string $key, array $vars = []): string
    {
        $text = self::TEXT[$key][$lang] ?? self::TEXT[$key]['en'];

        return strtr($text, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }

    private const TEXT = [
        'help' => [
            'en' => "I can answer questions about SafeLab: open alerts, sensor readings, who is on duty, and alert numbers for a period.\nTry: \"any alerts now?\", \"temperature in Lab 2\", \"who is on duty tonight?\", \"how many alerts this week?\" or /status. You can also send a voice message, or /call to talk.",
            'zh' => "我可以回答 SafeLab 的问题：现在的警报、传感器读数、谁在值班、某段时间的警报数字。\n试试：「现在有警报吗？」「Lab 2 温度多少？」「今晚谁值班？」「这周几次警报？」或 /status。也可以直接发语音，或发 /call 用讲的问。",
            'ms' => "Saya boleh jawab soalan SafeLab: amaran terbuka, bacaan sensor, siapa bertugas, dan jumlah amaran.\nCuba: \"ada amaran sekarang?\", \"suhu Lab 2\", \"siapa bertugas malam ini?\", \"berapa amaran minggu ini?\" atau /status. Anda juga boleh hantar mesej suara, atau /call untuk bercakap.",
        ],
        'not_safe_call' => [
            'en' => 'I cannot tell you a room is safe. Only a person who checks the room can decide that.',
            'zh' => '我不能判断房间是否安全，必须由到现场检查的人决定。',
            'ms' => 'Saya tidak boleh kata bilik itu selamat. Hanya orang yang memeriksa bilik boleh putuskan.',
        ],
        'checked_data' => [
            'en' => 'I could not back up every number in my answer, so here is the data straight from SafeLab:',
            'zh' => '我无法核实回答里的每个数字，以下是 SafeLab 系统直接给出的资料：',
            'ms' => 'Saya tidak dapat sahkan setiap nombor dalam jawapan saya, jadi ini data terus dari SafeLab:',
        ],
        'status_head' => ['en' => 'SafeLab status at {at}', 'zh' => 'SafeLab 现况（{at}）', 'ms' => 'Status SafeLab pada {at}'],
        'open' => ['en' => 'Open alerts: {n} ({waiting} waiting for someone to respond)', 'zh' => '未结束警报：{n}（{waiting} 个还没有人响应）', 'ms' => 'Amaran terbuka: {n} ({waiting} belum ada yang respon)'],
        'sensors' => ['en' => 'Sensors: {on} online, {off} offline', 'zh' => '传感器：{on} 在线，{off} 离线', 'ms' => 'Sensor: {on} dalam talian, {off} luar talian'],
        'offline_line' => ['en' => '• {sensor} ({room}) last seen {seen}', 'zh' => '• {sensor}（{room}）最后在线 {seen}', 'ms' => '• {sensor} ({room}) kali terakhir {seen}'],
        'no_alert' => ['en' => 'There is no alert #{id}.', 'zh' => '没有 #{id} 这个警报。', 'ms' => 'Tiada amaran #{id}.'],
        'responding' => ['en' => 'Responding: {who}', 'zh' => '响应人：{who}', 'ms' => 'Sedang respon: {who}'],
        'nobody' => ['en' => 'nobody yet', 'zh' => '还没有人', 'ms' => 'belum ada'],
        'closed' => ['en' => 'Closed as {outcome} by {by} at {at}: {note}', 'zh' => '已由 {by} 在 {at} 以 {outcome} 关闭：{note}', 'ms' => 'Ditutup sebagai {outcome} oleh {by} pada {at}: {note}'],
        'trigger' => ['en' => 'Trigger reading: {temp} °C, smoke {smoke}, flame {flame}', 'zh' => '触发读数：{temp} °C，烟雾 {smoke}，火焰 {flame}', 'ms' => 'Bacaan pencetus: {temp} °C, asap {smoke}, api {flame}'],
        'duty_head' => ['en' => 'On duty ({for}, {date}):', 'zh' => '值班人员（{for}，{date}）：', 'ms' => 'Bertugas ({for}, {date}):'],
        'duty_none' => ['en' => 'Nobody is rostered for {for} ({date}).', 'zh' => '{for}（{date}）没有排班。', 'ms' => 'Tiada sesiapa dijadualkan untuk {for} ({date}).'],
        'no_room' => ['en' => 'I could not find that room. Rooms with sensors: {rooms}', 'zh' => '找不到这个房间。有传感器的房间：{rooms}', 'ms' => 'Bilik itu tidak dijumpai. Bilik dengan sensor: {rooms}'],
        'reading' => ['en' => '• {room} ({sensor}, {health}): {temp} °C, humidity {hum}%, smoke {smoke} (alert above {tlimit} °C / smoke {slimit}), at {at}', 'zh' => '• {room}（{sensor}，{health}）：{temp} °C，湿度 {hum}%，烟雾 {smoke}（超过 {tlimit} °C / 烟雾 {slimit} 会警报），{at}', 'ms' => '• {room} ({sensor}, {health}): {temp} °C, kelembapan {hum}%, asap {smoke} (amaran melebihi {tlimit} °C / asap {slimit}), pada {at}'],
        'no_reading' => ['en' => '• {room} ({sensor}, {health}): no reading yet', 'zh' => '• {room}（{sensor}，{health}）：还没有读数', 'ms' => '• {room} ({sensor}, {health}): tiada bacaan lagi'],
        'stats' => [
            'en' => "Alerts {from} to {to}: {n}\nResolved {resolved}, false alarm {false}, still open {open}, escalated {esc}\nSensor offline alerts: {offline}\nMedian time until someone responded: {resp}",
            'zh' => "{from} 至 {to} 的警报：{n}\n已解决 {resolved}，误报 {false}，仍未结束 {open}，已升级 {esc}\n传感器离线警报：{offline}\n到有人响应的中位时间：{resp}",
            'ms' => "Amaran {from} hingga {to}: {n}\nSelesai {resolved}, penggera palsu {false}, masih terbuka {open}, dinaikkan {esc}\nAmaran sensor luar talian: {offline}\nMasa median sehingga ada yang respon: {resp}",
        ],
        'no_data' => ['en' => 'not measured', 'zh' => '没有数据', 'ms' => 'tiada data'],
        'denied' => ['en' => 'This Telegram account is not allowed to see that.', 'zh' => '这个 Telegram 账号没有权限查看。', 'ms' => 'Akaun Telegram ini tidak dibenarkan melihatnya.'],
    ];

    public static function period(string $t): ?string
    {
        return match (true) {
            (bool) preg_match('/last week|上周|上个星期|上星期|minggu lepas|minggu lalu/u', $t) => 'last_week',
            (bool) preg_match('/this week|本周|这周|这个星期|这星期|minggu ini/u', $t) => 'this_week',
            (bool) preg_match('/last month|上个月|bulan lepas|bulan lalu/u', $t) => 'last_month',
            (bool) preg_match('/this month|本月|这个月|bulan ini/u', $t) => 'this_month',
            (bool) preg_match('/yesterday|昨天|semalam/u', $t) => 'yesterday',
            (bool) preg_match('/how many|多少|几次|几个|berapa|response time|响应时间|masa respon/u', $t) && (bool) preg_match('/today|今天|hari ini/u', $t) => 'today',
            default => null,
        };
    }

    private function status(array $r, string $lang): string
    {
        if (isset($r['error'])) {
            return self::say($lang, 'denied');
        }
        $lines = [self::say($lang, 'status_head', ['at' => $r['checked_at']]), self::say($lang, 'open', ['n' => $r['open_alerts'], 'waiting' => $r['waiting_for_someone_to_respond']])];
        foreach ($r['most_urgent'] as $a) {
            $lines[] = $this->alertSummary($a);
        }
        $lines[] = self::say($lang, 'sensors', ['on' => $r['sensors_online'], 'off' => $r['sensors_offline']]);
        foreach ($r['offline_sensors'] as $s) {
            $lines[] = self::say($lang, 'offline_line', ['sensor' => $s['sensor'], 'room' => $s['room'] ?? '-', 'seen' => $s['last_seen'] ?? '-']);
        }

        return implode("\n", $lines);
    }

    private function alertSummary(array $a): string
    {
        return "• #{$a['alert_id']} {$a['type']} · {$a['severity']} · {$a['status']} · ".($a['room'] ?? '-')." · {$a['started']}";
    }

    private function alert(array $r, string $lang): string
    {
        if (isset($r['error'])) {
            return self::say($lang, 'denied');
        }
        if (($r['match'] ?? true) === false) {
            return preg_match('/#(\d+)/', $r['message'], $m) ? self::say($lang, 'no_alert', ['id' => $m[1]]) : $r['message'];
        }
        $lines = [$this->alertSummary($r), self::say($lang, 'responding', ['who' => $r['responding'] ? implode(', ', $r['responding']) : self::say($lang, 'nobody')])];
        if ($r['trigger_reading']) {
            $tr = $r['trigger_reading'];
            $lines[] = self::say($lang, 'trigger', ['temp' => $tr['temperature_c'] ?? '-', 'smoke' => $tr['smoke'] ?? '-', 'flame' => $tr['flame'] ? 'yes' : 'no']);
        }
        if ($r['closed']) {
            $c = $r['closed'];
            $lines[] = self::say($lang, 'closed', ['outcome' => $c['outcome'], 'by' => $c['by'] ?? '-', 'at' => $c['at'], 'note' => $c['closing_note'] ?? '-']);
        }

        return implode("\n", $lines);
    }

    private function duty(array $r, string $lang): string
    {
        if (isset($r['error'])) {
            return self::say($lang, $r['error'] === 'permission_denied' ? 'denied' : 'help');
        }
        if ($r['shifts'] === []) {
            return self::say($lang, 'duty_none', ['for' => $r['for'], 'date' => $r['date']]);
        }

        return implode("\n", [self::say($lang, 'duty_head', ['for' => $r['for'], 'date' => $r['date']]),
            ...array_map(fn ($s) => "• {$s['person']} · {$s['building']} · {$s['shift']}", $r['shifts'])]);
    }

    private function readings(array $r, string $lang): string
    {
        if (isset($r['error'])) {
            return self::say($lang, 'denied');
        }
        if (! $r['match']) {
            return self::say($lang, 'no_room', ['rooms' => implode(', ', $r['rooms_with_sensors'])]);
        }

        return implode("\n", array_map(function (array $s) use ($lang) {
            $vars = ['room' => $s['room'] ?? '-', 'sensor' => $s['sensor'], 'health' => $s['health']];
            if (! $s['latest']) {
                return self::say($lang, 'no_reading', $vars);
            }

            return self::say($lang, 'reading', $vars + [
                'temp' => $s['latest']['temperature_c'] ?? '-', 'hum' => $s['latest']['humidity_percent'] ?? '-', 'smoke' => $s['latest']['smoke'] ?? '-',
                'tlimit' => $s['alert_when']['temperature_c_above'], 'slimit' => $s['alert_when']['smoke_above'], 'at' => $s['latest']['taken'],
            ]);
        }, $r['sensors']));
    }

    private function stats(array $r, string $lang): string
    {
        if (isset($r['error'])) {
            return self::say($lang, 'denied');
        }
        $resp = $r['response_seconds']['responding'] ?? null;

        return self::say($lang, 'stats', [
            'from' => $r['from'], 'to' => $r['to'], 'n' => $r['alerts'], 'resolved' => $r['resolved'], 'false' => $r['false_alarms'],
            'open' => $r['still_open'], 'esc' => $r['escalated'], 'offline' => $r['sensor_offline_alerts'],
            'resp' => $resp && $resp['median'] !== null ? $resp['median'].' s' : self::say($lang, 'no_data'),
        ]);
    }
}
