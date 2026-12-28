<?php

namespace App\Services;

use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\FloorPlan;
use App\Models\MusterPoint;
use App\Models\NotificationRecipient;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Support\SchedulerStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * Whether the system is ready to protect a lab: the background jobs, the ways alerts reach people, the sensors and
 * the building records. Each check says what is wrong and how to fix it. It reads settings, never secrets.
 */
class SystemReadiness
{
    public const IGNORED_SETTING = 'system_check.ignored';

    public const BADGE_CACHE = 'system-check.fails';

    public function __construct(private readonly SensorHealthService $health, private readonly FireSafetyCompliance $fireSafety) {}

    /**
     * Status is ok, warn (works, but not fully), fail (something will not work), optional, or ignored: a warn or
     * fail an administrator chose to set aside for now, which keeps its old status in "was".
     *
     * @return Collection<int, array{group: string, key: string, status: string, title: string, detail: string, fix: ?string, url: ?string}>
     */
    public function checks(?string $host = null): Collection
    {
        $checks = collect([
            ...$this->server($host),
            ...$this->alerts(),
            ...$this->sensors(),
            ...$this->buildings(),
        ]);
        $ignored = self::ignored();
        // Once an ignored problem is fixed it stops being ignored, so it is counted again if it ever comes back.
        $fixed = $checks->where('status', 'ok')->pluck('key')->intersect($ignored);
        if ($fixed->isNotEmpty()) {
            $ignored = array_values(array_diff($ignored, $fixed->all()));
            SystemSetting::putValue(self::IGNORED_SETTING, $ignored);
        }

        return $checks->map(fn (array $check): array => in_array($check['status'], ['warn', 'fail'], true) && in_array($check['key'], $ignored, true)
            ? ['status' => 'ignored', 'was' => $check['status']] + $check
            : $check);
    }

    /** @return array{ok: int, warn: int, fail: int, ignored: int, total: int} */
    public static function counts(Collection $checks): array
    {
        $needed = $checks->where('status', '!=', 'optional');

        return ['ok' => $needed->where('status', 'ok')->count(), 'warn' => $needed->where('status', 'warn')->count(), 'fail' => $needed->where('status', 'fail')->count(), 'ignored' => $needed->where('status', 'ignored')->count(), 'total' => $needed->count()];
    }

    /** @return list<string> the keys of the checks set aside for now */
    public static function ignored(): array
    {
        return array_values(array_filter((array) SystemSetting::settingValue(self::IGNORED_SETTING, []), 'is_string'));
    }

    /** Sets a check aside, or counts it again, and refreshes the number in the menu. */
    public static function setIgnored(string $key, bool $ignore, ?int $by = null): SystemSetting
    {
        $keys = array_values(array_diff(self::ignored(), [$key]));
        $setting = SystemSetting::putValue(self::IGNORED_SETTING, $ignore ? [...$keys, $key] : $keys, false, $by);
        Cache::forget(self::BADGE_CACHE);

        return $setting;
    }

    private function check(string $group, string $key, string $status, string $title, string $detail, ?string $fix = null, ?string $url = null): array
    {
        return ['group' => $group, 'key' => $key, 'status' => $status, 'title' => $title, 'detail' => $detail, 'fix' => $status === 'ok' ? null : $fix, 'url' => $url];
    }

    private function server(?string $host): array
    {
        $group = 'Server';
        $scheduler = SchedulerStatus::current();
        $mailer = (string) config('mail.default');
        $checks = [
            $this->check($group, 'scheduler', $scheduler['running'] ? 'ok' : 'fail', 'Background checks are running',
                $scheduler['running'] ? 'Last ran at '.$scheduler['lastRun']->local()->format('H:i').'.' : ($scheduler['lastRun'] ? 'Last ran at '.$scheduler['lastRun']->local()->format('j M, H:i').'.' : 'They have not run since the cache was last cleared.').' Without them, offline sensors, unanswered alerts, scheduled reports and shift handovers are not noticed.',
                'Run php artisan schedule:work in a terminal and leave it open. After a restart, run it again.'),
            $this->check($group, 'mail', in_array($mailer, ['log', 'array'], true) ? 'warn' : 'ok', 'Emails are sent',
                in_array($mailer, ['log', 'array'], true) ? 'Emails (invitations, password resets, scheduled reports) are only written to the log file, so nobody receives them.' : 'Emails go out with the '.$mailer.' mailer.',
                'Set MAIL_MAILER=smtp and the MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD and MAIL_FROM_ADDRESS settings in the .env file, then run php artisan config:clear.'),
            $this->check($group, 'gd', extension_loaded('gd') ? 'ok' : 'warn', 'Image support (PHP GD) is installed',
                extension_loaded('gd') ? 'Photos and floor plan images can be processed.' : 'PHP cannot resize uploaded photos or put some images into PDFs.',
                'In php.ini, remove the ; in front of extension=gd, save and restart the server.'),
            $this->check($group, 'storage', file_exists(public_path('storage')) ? 'ok' : 'fail', 'Uploaded files can be shown',
                file_exists(public_path('storage')) ? 'Floor plans and photos are served from public/storage.' : 'Floor plans and photos are saved but cannot be shown on pages.',
                'Run php artisan storage:link once.'),
            $this->check($group, 'build', file_exists(public_path('build/manifest.json')) ? 'ok' : 'fail', 'Page styles and scripts are built',
                file_exists(public_path('build/manifest.json')) ? 'The built styles and scripts are in public/build.' : 'Pages will show without styles or live updates.',
                'Run npm install, then npm run build.'),
            $this->check($group, 'debug', config('app.debug') ? 'warn' : 'ok', 'Error details are hidden from visitors',
                config('app.debug') ? 'Debug mode is on, so an error shows code and settings to whoever sees it. Fine while building, not for real use.' : 'Debug mode is off.',
                'Set APP_DEBUG=false in the .env file before the system is used for real, then run php artisan config:clear.'),
        ];
        $attacked = app(SignInSecurity::class)->underAttack();
        $checks[] = $this->check($group, 'sign-ins', $attacked->isEmpty() ? 'ok' : 'warn', 'No one is guessing passwords',
            $attacked->isEmpty() ? 'No account had '.SignInSecurity::FAILURE_LIMIT.' or more wrong passwords in the last 24 hours.'
                : $attacked->map(fn (array $target) => ($target['user']->full_name ?: $target['user']->name).' ('.$target['user']->email.'): '.$target['count'].' wrong passwords, last '.$target['last']->diffForHumans().($target['ips'] ? ' from '.implode(', ', $target['ips']) : ''))->join('; ').'.',
            'Ask the person whether it was them. If not, reset their password from People & access and tell them to pick a new one.',
            route('admin.users', ['search' => $attacked->first()['user']->email ?? null]));

        // The demo seeder creates these two with the password "password"; on a network anyone could sign in with them.
        $demo = User::query()->whereIn('email', ['admin@smartlab.test', 'duty@smartlab.test'])->where('user_status', 'Active')->get()
            ->filter(fn (User $user) => Hash::check('password', $user->password));
        $checks[] = $this->check($group, 'demo-passwords', $demo->isEmpty() ? 'ok' : 'fail', 'Demo accounts do not use the demo password',
            $demo->isEmpty() ? 'No active demo account still signs in with "password".' : $demo->pluck('email')->join(' and ').' still '.($demo->count() > 1 ? 'sign' : 'signs').' in with "password". Anyone on the same network can open the admin pages with it.',
            'Sign in as that account and change the password under Profile, or set a new one from People & access.',
            route('admin.users', ['search' => $demo->first()?->email]));

        if ($host !== null && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $checks[] = $this->check($group, 'network', 'warn', 'Phones can reach the system',
                'You are using '.$host.', which only this computer can open. QR codes for the assembly point, lab doors and the fire brigade will not open on phones.',
                'Start the server with php artisan serve --host=0.0.0.0 and open the system from this computer\'s network address, for example http://192.168.1.20:8000.');
        }

        return $checks;
    }

    private function alerts(): array
    {
        $group = 'Alerts reach people';
        $telegram = TelegramBotSetting::query()->active()->latest('id')->first();
        $telegramReady = $telegram ? $telegram->bot_token && $telegram->default_chat_id : config('services.telegram.bot_token') && config('services.telegram.chat_id');
        $push = (bool) config('services.firebase.project_id');
        $recipients = NotificationRecipient::query()->where('is_active', true)->count();
        $gaps = collect(range(0, 23))->map(fn (int $hour) => now()->startOfHour()->addHours($hour)->addMinutes(30))
            ->reject(fn ($moment) => DutyRoster::query()->onDutyAt($moment)->exists());
        $firstGap = $gaps->first()?->copy()->startOfHour();

        return [
            $this->check($group, 'telegram', $telegramReady ? ($telegram?->tested_at ? 'ok' : 'warn') : 'fail', 'Telegram alerts are set up',
                $telegramReady ? ($telegram?->tested_at ? 'Last tested '.$telegram->tested_at->local()->format('j M, H:i').'.' : 'The bot is set up but has never been tested.') : 'Without a bot token and chat ID, alerts only reach people who have the page or the app open.',
                $telegramReady ? 'Click Test Connection in Settings.' : 'Add the bot token and chat ID in Settings.', route('admin.settings')),
            $this->check($group, 'recipients', $recipients > 0 ? 'ok' : 'warn', 'Someone receives Telegram alerts',
                $recipients > 0 ? $recipients.' active '.str('recipient')->plural($recipients).'.' : 'Nobody is on the Telegram list apart from the default chat.',
                'Add people in Notifications, Recipients.', route('admin.notifications')),
            $this->check($group, 'push', $push ? 'ok' : 'warn', 'Phone app notifications are set up',
                $push ? 'Alerts are sent to the mobile app.' : 'The mobile app only shows alerts while it is open.',
                'Set FIREBASE_PROJECT_ID (and the Firebase sign-in) in the .env file.'),
            $this->check($group, 'roster', $gaps->isEmpty() ? 'ok' : 'warn', 'Someone is on duty for the next 24 hours',
                $gaps->isEmpty() ? 'Every hour of the next day is covered in the duty roster.' : 'Nobody is rostered for '.$gaps->count().' of the next 24 hours, starting '.$firstGap->local()->format('D H:i').'. Telegram alerts for staff linked to the roster do not reach anyone then.',
                'Add shifts in Duty roster.', route('admin.duty-roster')),
            $this->check($group, 'gemini', $telegram?->gemini_api_key ? 'ok' : 'optional', 'AI replies in Telegram (optional)',
                $telegram?->gemini_api_key ? 'Gemini answers questions sent to the Telegram bot.' : 'Not needed for alerts. With a Gemini key, the Telegram bot can answer questions in plain words.',
                'Add a Gemini API key in Settings if you want it.', route('admin.settings')),
        ];
    }

    private function sensors(): array
    {
        $group = 'Sensors';
        $nodes = SensorNode::query()->with(['area', 'latestReading'])->where('node_status', '!=', 'Inactive')->orderBy('node_code')->get();
        $rooms = Area::query()->inUse()->orderBy('name')->get();
        $unwatched = $rooms->reject(fn (Area $room) => $nodes->contains('area_id', $room->id));
        $offline = $nodes->filter(fn (SensorNode $node) => $this->health->status($node) !== 'Online');
        $noKey = $nodes->whereNull('device_key_hash');

        return [
            $this->check($group, 'rooms', $unwatched->isEmpty() ? 'ok' : 'warn', 'Every room has a sensor',
                $unwatched->isEmpty() ? 'All '.$rooms->count().' rooms are watched.' : self::names($unwatched->pluck('name')).' '.($unwatched->count() === 1 ? 'has' : 'have').' no sensor.',
                'Add a sensor for each room in All sensors.', route('admin.sensor-nodes')),
            $this->check($group, 'online', $nodes->isEmpty() ? 'fail' : ($offline->isEmpty() ? 'ok' : 'warn'), 'Sensors are reporting',
                $nodes->isEmpty() ? 'There are no sensors yet.' : ($offline->isEmpty() ? 'All '.$nodes->count().' sensors reported recently.' : self::names($offline->pluck('node_code')).' '.($offline->count() === 1 ? 'is' : 'are').' not reporting.'),
                $nodes->isEmpty() ? 'Add a sensor in All sensors.' : 'Check the board\'s power and Wi-Fi. The Device simulator can stand in for a board while it is being fixed.', route('admin.sensor-nodes')),
            $this->check($group, 'keys', $noKey->isEmpty() ? 'ok' : 'warn', 'Every sensor has a device key',
                $noKey->isEmpty() ? 'Each sensor can sign its readings.' : self::names($noKey->pluck('node_code')).' '.($noKey->count() === 1 ? 'has' : 'have').' no device key, so readings from '.($noKey->count() === 1 ? 'it' : 'them').' are refused.',
                'Make a key for each sensor in All sensors and put it on the board.', route('admin.sensor-nodes')),
        ];
    }

    private function buildings(): array
    {
        $group = 'Buildings and fire safety';
        $buildings = Building::query()->inUse()->orderBy('name')->get();
        $noPlan = $buildings->reject(fn (Building $building) => FloorPlan::query()->where('building_id', $building->id)->whereNull('area_id')->where('status', 'Published')->exists());
        $noPoint = $buildings->reject(fn (Building $building) => MusterPoint::query()->where('building_id', $building->id)->exists());
        $fire = $this->fireSafety->summary();

        return [
            $this->check($group, 'plans', $buildings->isEmpty() ? 'fail' : ($noPlan->isEmpty() ? 'ok' : 'warn'), 'Every building has a floor plan',
                $buildings->isEmpty() ? 'There are no buildings yet.' : ($noPlan->isEmpty() ? 'The lobby screen and fire brigade page can show where the fire is.' : self::names($noPlan->pluck('name')).' '.($noPlan->count() === 1 ? 'has' : 'have').' no published floor plan, so its screens cannot show where the fire is or which exit to use.'),
                'Upload and publish a floor plan in New building setup.', route('admin.setup')),
            $this->check($group, 'assembly', $buildings->isNotEmpty() && $noPoint->isEmpty() ? 'ok' : 'warn', 'Every building has an assembly point',
                $noPoint->isEmpty() ? 'Roll calls start by themselves when a fire is detected.' : self::names($noPoint->pluck('name')).' '.($noPoint->count() === 1 ? 'has' : 'have').' no assembly point, so no roll call starts there during a fire.',
                'Save an assembly point for each building on the Roll call page.', route('admin.roll-call')),
            $this->check($group, 'fire-checks', $fire['score'] >= 80 ? 'ok' : 'warn', 'Ready for a BOMBA inspection',
                'Fire safety checks score: '.$fire['score'].'%.',
                'Open Fire safety checks and work through To fix.', route('admin.fire-safety')),
        ];
    }

    private static function names(Collection $names): string
    {
        return $names->count() > 3 ? $names->take(3)->join(', ').' and '.($names->count() - 3).' more' : $names->join(', ', ' and ');
    }
}
