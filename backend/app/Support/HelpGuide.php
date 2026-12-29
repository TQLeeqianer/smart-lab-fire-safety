<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The in-app user guide: short, task-based guides that each show only the
 * steps the signed-in person is allowed to do. Each step can open the page it
 * talks about.
 */
class HelpGuide
{
    public const LANGUAGES = ['en' => 'English', 'zh' => '中文', 'ms' => 'Bahasa Melayu'];

    /** For the lang attribute, so browsers pick the right fonts and screen readers the right voice. */
    public const LANGUAGE_TAGS = ['en' => 'en', 'zh' => 'zh-Hans', 'ms' => 'ms'];

    /** Wording on the Help page itself, outside the guides. */
    private const PAGE_TEXT = [
        'Help',
        'Short guides for everyday tasks. Pick what you want to do; Show me opens the page and points out where to click.',
        'Buttons and page names are left in English, as they appear on screen.',
        'Words and common questions',
        'What the labels on alerts mean, and answers to what new users ask most.',
        'Start here',
        'More',
        'The guides under Start here follow one alert, from the sensor to the report. The guides under More are for the pages under More at the bottom of the menu.',
    ];

    /**
     * The guides this person may read: first the main line (one alert from the sensor to the report), then the
     * guides for the pages under More, marked 'more'.
     *
     * @return list<array{key: string, title: string, icon: string, intro: string, steps: list<array{text: string, url: ?string, link: ?string}>, more: bool}>
     */
    public static function for(User $user, string $language = 'en'): array
    {
        $guides = [];

        foreach (self::definition() as $guide) {
            if (! self::allowed($user, $guide['permission'])) {
                continue;
            }

            $steps = [];
            foreach ($guide['steps'] as $step) {
                if (isset($step['permission']) && ! self::allowed($user, $step['permission'])) {
                    continue;
                }
                $linked = isset($step['route']) && self::allowed($user, $step['routePermission'] ?? $guide['permission']);
                $steps[] = [
                    'text' => self::text($step['text'], $language),
                    'url' => $linked ? route($step['route'], isset($step['spot']) ? ['show' => $step['spot']] : []) : null,
                    'link' => $linked ? self::text(isset($step['spot']) ? 'Show me' : $step['link'], $language) : null,
                ];
            }

            $guides[] = ['key' => $guide['key'], 'title' => self::text($guide['title'], $language), 'icon' => $guide['icon'], 'intro' => self::text($guide['intro'], $language), 'steps' => $steps, 'more' => $guide['more'] ?? false];
        }

        return $guides;
    }

    /** The language the guide is read in: ?lang= when given, otherwise the reader's last choice, otherwise English. */
    public static function language(Request $request): string
    {
        foreach ([$request->query('lang'), $request->cookie('help_lang')] as $language) {
            if (is_string($language) && array_key_exists($language, self::LANGUAGES)) {
                return $language;
            }
        }

        return 'en';
    }

    /**
     * The guide's wording in another language. Translations live in resources/help, keyed by the English text;
     * buttons and page names stay in English there because that is how they read on screen.
     */
    public static function text(string $english, string $language): string
    {
        static $translations = [];
        if ($language === 'en' || ! array_key_exists($language, self::LANGUAGES)) {
            return $english;
        }
        $translations[$language] ??= require resource_path("help/{$language}.php");

        return $translations[$language][$english] ?? $english;
    }

    /** Every English sentence the guide can show, so tests can check each has a translation. */
    public static function englishTexts(): array
    {
        $texts = ['Show me', ...self::PAGE_TEXT];
        foreach (self::definition() as $guide) {
            array_push($texts, $guide['title'], $guide['intro']);
            foreach ($guide['steps'] as $step) {
                $texts[] = $step['text'];
                if (isset($step['link'])) {
                    $texts[] = $step['link'];
                }
            }
        }
        $faq = self::faq();
        foreach ($faq['terms'] as [, $meaning]) {
            $texts[] = $meaning;
        }
        foreach ($faq['questions'] as [$question, $answer]) {
            array_push($texts, $question, $answer);
        }

        return array_values(array_unique($texts));
    }

    /** The guide about the page being viewed, for the help button in the top bar. */
    public static function topicFor(User $user, Request $request): ?string
    {
        foreach (self::definition() as $guide) {
            if ($request->routeIs(...$guide['pages']) && self::allowed($user, $guide['permission'])) {
                return $guide['key'];
            }
        }

        return null;
    }

    /** @return list<array{key: string, title: string, icon: string, intro: string, permission: string|list<string>, pages: list<string>, steps: list<array<string, string>>}> */
    private static function definition(): array
    {
        return [
            [
                'key' => 'getting-around', 'title' => 'Find your way around', 'icon' => 'house', 'permission' => 'admin.access',
                'intro' => 'What each part of the portal is for.',
                'pages' => ['admin.dashboard', 'admin.profile', 'admin.help'],
                'steps' => [
                    ['text' => 'Home shows what needs attention now: the most serious open alert at the top, the rooms, active alerts, who is on duty and any sensor that needs a look.', 'route' => 'admin.dashboard', 'link' => 'Open Home', 'routePermission' => 'dashboard.view'],
                    ['text' => 'The menu on the left (behind the menu button on a phone) follows one line: a sensor detects a problem, the person on duty is told which room, someone responds, and the report shows how fast. Places is your buildings, rooms, equipment and sensors. Response is alerts, the duty roster, drills and roll call. Admin is people, notifications, reports and settings. Every other page, such as repairs, fire safety checks and hot work permits, is under More at the bottom of the menu. You only see the pages your role allows.'],
                    ['text' => 'The question mark at the top of every page opens the guide for that page.', 'route' => 'admin.dashboard', 'link' => 'Open Home', 'routePermission' => 'dashboard.view', 'spot' => 'help-button'],
                    ['text' => 'To jump straight to something, press Ctrl+K (Cmd+K on a Mac) or click Search at the top, and type part of a room, sensor code, piece of equipment, alert number such as #12, person or page. Use the arrow keys and Enter to open a result. You only see results you are allowed to open.', 'route' => 'admin.dashboard', 'link' => 'Open Home', 'routePermission' => 'dashboard.view', 'spot' => 'global-search'],
                    ['text' => 'The moon and sun button at the top switches between dark and light mode. Your name at the bottom of the menu opens your profile, where you can change your password.', 'route' => 'admin.profile', 'link' => 'Open your profile', 'spot' => 'change-password'],
                    ['text' => 'Your profile also lists your recent sign-ins and wrong passwords, with the browser and network address. If someone typed a wrong password on your account since you last signed in, a yellow warning shows at the top; if it was not you, change your password. Administrators also see a warning on Home and in System check when one account gets 5 or more wrong passwords in a day.', 'route' => 'admin.profile', 'link' => 'Open your profile', 'spot' => 'sign-in-history'],
                    ['text' => 'Forgot your password? Click Forgot your password? on the sign-in page (or Forgot password? in the app), enter your email and open the link we email you. The link works once, for 60 minutes, and signs you out of the app on every phone. No email? Ask an administrator to send you a link from People.'],
                ],
            ],
            [
                'key' => 'alerts', 'title' => 'Handle an alert', 'icon' => 'bell-ring', 'permission' => 'alert.view',
                'intro' => 'What to do from the moment a sensor detects a problem until the room is safe again.',
                'pages' => ['admin.alerts', 'admin.areas.twin'],
                'steps' => [
                    ['text' => 'When a sensor detects a problem, a notice pops up in the bottom-right corner of whatever page you are on, and the Alerts count in the menu goes up. Click Open on the notice, or go to Alerts.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-list'],
                    ['text' => 'New alerts are also read out loud in English, Chinese and Malay, so people away from the screen hear them. The speaker button at the top turns this off on your computer; turning it back on plays a short test. The browser only speaks after you have clicked something on the page once.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'voice-toggle'],
                    ['text' => 'If this computer loses the server, for example the server stopped or the Wi-Fi dropped, a red bar appears at the top of every page: new alerts will not show until it is back. It retries by itself every few seconds and turns green when the connection is back. If it says you have been signed out, sign in again or alerts stop updating.'],
                    ['text' => 'The most serious open alert is at the top of the list. Click it to see the room, the readings that set it off and who is already responding.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-detail'],
                    ['text' => 'Each open fire alert says how sure it is: Likely real, Needs checking or Possibly a false alarm, with the reasons. A flame, smoke and heat together, readings that stay high or a second sensor agreeing make it more likely; hot work in the room, a single odd reading, past false alarms or a sensor with a flat battery make it less likely. Use it to decide what to check first, never to skip checking.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-confidence'],
                    ['text' => 'Before going in, read the fire card above the buttons. Based on what is in the room, it says whether water is safe, which extinguisher to take and where the nearest one is. Each room page shows the same card.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'fire-advice'],
                    ['text' => 'Who is in the room, below the buttons, lists everyone who signed in at the lab door QR code and has not signed out, and who left after the alert. The Telegram alert says the same. Not everyone signs in, so check the room anyway.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-inside'],
                    ['text' => 'Click I\'m responding so the team knows someone is on it, and write what you see in Notes. If nobody acknowledges within 2 minutes, the team is alerted again.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-respond', 'permission' => 'alert.acknowledge'],
                    ['text' => 'When the room is safe, write Resolution remarks (required: what you found and how it was closed) and click Resolve. If nothing was actually wrong, write why and click False Alarm instead.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'alert-respond', 'permission' => 'alert.resolve'],
                    ['text' => 'The progress bar on each alert shows how far it has got: detected, team notified, someone responding and closed. If someone else acknowledges or closes the alert first, the page tells you who and when.'],
                    ['text' => 'To see where the fire could go next, click Open room in 3D at the top of the alert and press play on Fire spread at the bottom. It shows the next 3 minutes: which items catch fire, which exits get cut off and the way out that stays open. The spread is an estimate.'],
                    ['text' => 'While the alert is open, Live room map at the bottom shows the room on its floor plan. To look back at what happened, open Alert report (PDF).'],
                    ['text' => 'For your records or a BOMBA visit, click Alert report (PDF) at the bottom of the alert. It puts the readings, who did what and when, the equipment in the room and the fire advice on one printable report with space to sign.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'spot' => 'incident-report'],
                ],
            ],
            [
                'key' => 'sensors', 'title' => 'Add and look after sensors', 'icon' => 'radio-tower', 'permission' => 'sensor.manage',
                'intro' => 'Registering a sensor board, keeping it connected and checking its readings.',
                'pages' => ['admin.sensor-nodes', 'admin.sensor-nodes.history', 'admin.threshold-trial', 'admin.repairs'],
                'steps' => [
                    ['text' => 'In All sensors, click Add Sensor and choose the building, room and where in the room it is installed.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'add-sensor'],
                    ['text' => 'A device key is shown once. Copy it into the ESP32 board, or into the Device simulator. If it is lost, Rotate key makes a new one and the old key stops working.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'rotate-key'],
                    ['text' => 'Each sensor shows its latest temperature and smoke reading and when it last reported. Its history page charts the readings from the last hour up to the last 90 days, or on a day you pick.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'sensor-history'],
                    ['text' => 'A sensor that is no longer used can be taken off the list: click Deactivate first, then Remove. Its readings and alerts are kept. Show removed lists removed sensors, and Restore brings one back.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors'],
                    ['text' => 'May go offline soon, at the top of All sensors, lists sensors that are still online but likely to stop: a battery running down, a weak Wi-Fi signal, missed check-ins or frequent drop-outs this week, each with what to do. To try it, turn on a board problem in the Device simulator.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'sensor-forecast'],
                    ['text' => 'Readings that look wrong, under it, checks each sensor\'s last 6 hours of readings for faults that can hide a fire or set off false alarms: a value that has not changed at all for 2 hours (a frozen sensor), values a lab cannot have such as below 0 °C, readings that jump and come straight back (a loose wire), and a flame sensor that stays on with no heat or smoke (sunlight on it). Each comes with what to check. To try it, turn on Loose sensor wire in the Device simulator and wait a few minutes.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'sensor-reading-check'],
                    ['text' => 'Too many false alarms from one sensor? Try thresholds, under Places, replays its past readings against other temperature and smoke levels: how often it would have alerted, which false alarms it would have avoided and whether a real fire would have been missed or caught later. It suggests levels, and Use these thresholds changes them for that sensor.', 'route' => 'admin.threshold-trial', 'link' => 'Open Try thresholds', 'spot' => 'threshold-recommend'],
                    ['text' => 'If a sensor stops reporting, a Sensor Offline alert is raised within about a minute. The alarm levels for heat and smoke are under Alarm levels at the top of All sensors; each sensor card says which levels it uses.', 'route' => 'admin.sensor-nodes', 'link' => 'Open All sensors', 'spot' => 'sensor-policy', 'routePermission' => 'settings.manage'],
                    ['text' => 'For a broken sensor or piece of equipment, open a ticket in Repairs so it is tracked until it is fixed.', 'route' => 'admin.repairs', 'link' => 'Open Repairs', 'spot' => 'add-ticket', 'routePermission' => 'settings.manage'],
                ],
            ],
            [
                'key' => 'duty-roster', 'title' => 'Plan who is on duty', 'icon' => 'contact-round', 'permission' => 'roster.manage',
                'intro' => 'Making sure someone is always there to respond.',
                'pages' => ['admin.duty-roster'],
                'steps' => [
                    ['text' => 'In Duty roster, click Assign Personnel and pick the person, the building, the date and the shift. Choose Repeat to add the same shift every day, every weekday or every week up to a last day. For a night shift, make the end time earlier than the start, such as 22:00 to 06:00.', 'route' => 'admin.duty-roster', 'link' => 'Open Duty roster', 'spot' => 'assign-personnel'],
                    ['text' => 'Switch between Week, Month and List, and use Previous, Today and Next to move around. Go to date jumps to any day.', 'route' => 'admin.duty-roster', 'link' => 'Open Duty roster', 'spot' => 'roster-views'],
                    ['text' => 'Home shows who is on duty right now. Duty staff get alerts on the mobile app, where they acknowledge and close them.'],
                ],
            ],
            [
                'key' => 'notifications', 'title' => 'Send alerts to Telegram', 'icon' => 'send', 'permission' => 'settings.manage',
                'intro' => 'Getting alerts on Telegram as well as the mobile app.',
                'pages' => ['admin.notifications', 'admin.notifications.sent', 'admin.settings'],
                'steps' => [
                    ['text' => 'In Settings, check the Telegram channel with Test Connection.', 'route' => 'admin.settings', 'link' => 'Open Settings', 'spot' => 'telegram-test'],
                    ['text' => 'In Notifications, click Add Recipient for each person or group chat that should get alerts. A recipient linked to a staff member only gets them during that person\'s duty shift.', 'route' => 'admin.notifications', 'link' => 'Open Notifications', 'spot' => 'add-recipient'],
                    ['text' => 'Sent messages lists every alert that went out and whether it arrived.', 'route' => 'admin.notifications.sent', 'link' => 'Open Sent messages', 'routePermission' => 'audit.view'],
                ],
            ],
            [
                'key' => 'reports', 'title' => 'Reports and records', 'icon' => 'chart-no-axes-column', 'permission' => ['report.export', 'audit.view'],
                'intro' => 'Summaries for management and a record of who did what.',
                'pages' => ['admin.reports', 'admin.reports.*', 'admin.activity-log'],
                'steps' => [
                    ['text' => 'In Reports, pick the dates and click Apply, then export as PDF, Excel or an alerts CSV.', 'route' => 'admin.reports', 'link' => 'Open Reports', 'spot' => 'report-export', 'permission' => 'report.export'],
                    ['text' => 'Early warning on the same page shows how many fire alerts had a warning first, how much earlier it came, how many warnings settled on their own and the value of the equipment in those rooms. Home shows the same for this month.', 'route' => 'admin.reports', 'link' => 'Open Reports', 'spot' => 'early-warning', 'permission' => 'report.export'],
                    ['text' => 'How alerts were handled, under Early warning in Reports, shows how fast people answered, which rooms raise the most false alarms, who answered first and a chart of the days and hours alerts happen. Use it to find a badly placed sensor or a time of day that needs more cover. Export PDF includes it.', 'route' => 'admin.reports', 'link' => 'Open Reports', 'spot' => 'alert-analytics'],
                    ['text' => 'How fast the system responds, further down in Reports, times every step from the sensor reading to the alert reaching the server, showing on the web and in the app, the Telegram message, someone responding and the alert being closed. Click Response times CSV to use the numbers in a report.', 'route' => 'admin.reports', 'link' => 'Open Reports', 'spot' => 'response-times', 'permission' => 'report.export'],
                    ['text' => 'Scheduled reports makes a PDF or CSV report on a regular schedule and emails it. Click Add Schedule to set one up.', 'route' => 'admin.reports.scheduled', 'link' => 'Open Scheduled reports', 'spot' => 'add-schedule', 'permission' => 'settings.manage'],
                    ['text' => 'The Activity log records who did what and when. Filter it and click Export CSV to keep a copy.', 'route' => 'admin.activity-log', 'link' => 'Open Activity log', 'spot' => 'activity-export', 'permission' => 'audit.view'],
                ],
            ],
            [
                'key' => 'people', 'title' => 'Give people access', 'icon' => 'users-round', 'permission' => 'user.manage',
                'intro' => 'Adding staff and deciding what each of them can do.',
                'pages' => ['admin.users', 'admin.access-requests'],
                'steps' => [
                    ['text' => 'In People, click Invite user and enter their name, email and role. They get an email with a link to set their password.', 'route' => 'admin.users', 'link' => 'Open People', 'spot' => 'invite-user'],
                    ['text' => 'If someone forgot their password, open People, click the pencil next to their name and click Send password reset link. They get an email to choose a new password; you never see it. Only a Lab Manager can do this for a Lab Manager.', 'route' => 'admin.users', 'link' => 'Open People'],
                    ['text' => 'People can also ask for access from the sign-in page. Their requests appear in Access requests, with a count in the menu, for you to approve or reject.', 'route' => 'admin.access-requests', 'link' => 'Open Access requests', 'spot' => 'access-list'],
                    ['text' => 'Role Profiles on the People page shows what each role is allowed to do.', 'route' => 'admin.users', 'link' => 'Open People', 'spot' => 'role-profiles'],
                ],
            ],
            [
                'key' => 'fire-demo', 'more' => true, 'title' => 'Try a 5-minute fire demo', 'icon' => 'flame', 'permission' => 'sensor.manage',
                'intro' => 'Walk through a whole fire, from the first warning to closing the alert, with the Device simulator standing in for the ESP32 board. Good for training and presentations. The readings and alerts are real, so tell the team before you start.',
                'pages' => ['admin.demo', 'admin.device-simulator'],
                'steps' => [
                    ['text' => 'The quickest way, and the best one for a presentation: open Demo mode, pick a room and click Start demo. It plays the whole fire by itself in six steps (all normal, early warning, fire, someone responds, roll call, alert closed) and shows what to say beside each step. Everything is practice: it never counts in reports and no Telegram or phone messages go out.', 'route' => 'admin.demo', 'link' => 'Open Demo mode', 'spot' => 'demo-start'],
                    ['text' => 'Open the lobby screen on a second screen before you start, to show the exits change during the fire. Pause or Next step lets you go at your own pace. At the end, Remove this run and start over deletes the practice records.', 'route' => 'admin.demo', 'link' => 'Open Demo mode', 'spot' => 'demo-steps'],
                    ['text' => 'To drive the fire yourself with the Device simulator instead, follow the steps below. Its readings and alerts are real, so tell the team first.'],
                    ['text' => 'Open the Device simulator, pick a sensor and paste its device key. No key at hand? Click Make a new key. Then click Connect.', 'route' => 'admin.device-simulator', 'link' => 'Open Device simulator', 'spot' => 'sim-connect'],
                    ['text' => 'Click Fire starting. The heat climbs about 15 °C a minute and smoke builds up.', 'route' => 'admin.device-simulator', 'link' => 'Open Device simulator', 'spot' => 'sim-scenarios'],
                    ['text' => 'About 20 seconds in, a Rapid Temperature Rise warning pops up in the corner. About a minute later the heat passes the alarm level and a High Temperature alert follows, then a Flame Detected alert at about 90 seconds.', 'permission' => 'alert.view'],
                    ['text' => 'Click Open on the notice, write a remark and click I\'m responding.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'routePermission' => 'alert.view', 'permission' => 'alert.acknowledge', 'spot' => 'alert-respond'],
                    ['text' => 'Back in the simulator, click Back to normal. Then close each alert on the Alerts page with Resolve.', 'route' => 'admin.alerts', 'link' => 'Open Alerts', 'routePermission' => 'alert.view', 'permission' => 'alert.resolve', 'spot' => 'alert-list'],
                    ['text' => 'Click Disconnect when you finish. With no more reports from the board, a Sensor Offline alert appears within about a minute while background checks are running. It closes itself when the sensor connects again.'],
                ],
            ],
            [
                'key' => 'system-check', 'more' => true, 'title' => 'Check the system is ready', 'icon' => 'shield-check', 'permission' => 'settings.manage',
                'intro' => 'Before a presentation or real use, make sure nothing the alerts depend on is missing.',
                'pages' => ['admin.system-check'],
                'steps' => [
                    ['text' => 'System check, under Admin, goes through everything the system needs: background checks running, emails, image support, Telegram, phone notifications, someone on duty for the next 24 hours, a sensor in every room and reporting, floor plans and assembly points. Each item says Ready, Check or Fix this, with how to fix it.', 'route' => 'admin.system-check', 'link' => 'Open System check', 'spot' => 'system-check-summary'],
                    ['text' => 'The number next to System check in the menu counts the things that will not work until fixed. Click Check again after fixing something. Opening the system from 127.0.0.1 also warns that phones cannot open the QR codes.', 'route' => 'admin.system-check', 'link' => 'Open System check'],
                    ['text' => 'If a problem is known and accepted for now, such as demo passwords before a presentation, click Ignore for now under it. The menu stops counting it, the page still lists it as ignored, and Count it again brings it back.', 'route' => 'admin.system-check', 'link' => 'Open System check', 'spot' => 'system-check-ignore'],
                ],
            ],
            [
                'key' => 'building-setup', 'more' => true, 'title' => 'Set up a new building', 'icon' => 'square-plus', 'permission' => 'settings.manage',
                'intro' => 'The order to follow so every room is watched by a sensor and shows up for staff.',
                'pages' => ['admin.places', 'admin.setup', 'admin.buildings.setup', 'admin.buildings.floor-plans.*', 'admin.buildings.twin', 'admin.areas.twin.builder'],
                'steps' => [
                    ['text' => 'In Buildings & rooms, click Add building and give it a name and a code.', 'route' => 'admin.places', 'link' => 'Open Buildings & rooms', 'spot' => 'add-building'],
                    ['text' => 'You land on the building page. Its setup bar lists the steps below in order, ticks each one off and has a button for the next one.'],
                    ['text' => 'Upload a floor plan for each floor. A photo, scan or drawing is fine; the system looks for rooms on it.'],
                    ['text' => 'Name each outline the system finds as a room: pick a room you already added, or choose New room to create it from the outline. Each room needs an outline so it can be shown in 3D and linked to its sensors.'],
                    ['text' => 'Place the sensors. Add the sensor first, then click where it is installed. A room is only watched once it has a sensor placed on its plan.'],
                    ['text' => 'Add equipment if you like. Valuable or dangerous items let an alert say what is at risk.'],
                    ['text' => 'Publish the floor plan. Staff only see published plans.'],
                ],
            ],
            [
                'key' => 'equipment', 'more' => true, 'title' => 'Record equipment', 'icon' => 'package', 'permission' => 'asset.manage',
                'intro' => 'Keeping a list of what is in each room, so an alert can say what is at risk.',
                'pages' => ['admin.assets', 'admin.equipment-kinds', 'admin.buildings.rooms.*'],
                'steps' => [
                    ['text' => 'In All equipment, click Add equipment and choose its kind, room and value.', 'route' => 'admin.assets', 'link' => 'Open All equipment', 'spot' => 'add-equipment'],
                    ['text' => 'Name chemicals the way they appear on the label, such as Acetone or Hydrogen peroxide 30%. All equipment then lists chemicals kept in the same room that must be stored apart, like a solvent next to an oxidizer or bleach next to an acid, with what can happen and how to store them. Adding one next to a chemical it reacts with shows a warning.', 'route' => 'admin.assets', 'link' => 'Open All equipment', 'spot' => 'chemical-storage'],
                    ['text' => 'Equipment kinds sets the category, risk level and 3D look for each kind of item.', 'route' => 'admin.equipment-kinds', 'link' => 'Open Equipment kinds', 'spot' => 'add-type', 'routePermission' => 'settings.manage'],
                    ['text' => 'When an alert starts, the equipment in that room is recorded with it, together with how far each item is from the sensor.'],
                ],
            ],
            [
                'key' => 'drills', 'more' => true, 'title' => 'Run and review fire drills', 'icon' => 'list-checks', 'permission' => 'drill.view',
                'intro' => 'Practising the response and seeing how well it went.',
                'pages' => ['admin.drills', 'admin.safety-drills.*'],
                'steps' => [
                    ['text' => 'Drills are planned and started from the mobile app.'],
                    ['text' => 'While a drill is running, Watch live in Drills opens the room so you can follow it.', 'route' => 'admin.drills', 'link' => 'Open Drills', 'spot' => 'drill-list'],
                    ['text' => 'When it ends, Scorecard shows the score out of 100 and where the team missed a target.', 'route' => 'admin.drills', 'link' => 'Open Drills', 'spot' => 'drill-list'],
                    ['text' => 'The time targets the score is measured against are set under Safety Drill Training Targets in Settings.', 'route' => 'admin.settings', 'link' => 'Open Settings', 'spot' => 'drill-targets', 'routePermission' => 'settings.manage', 'permission' => 'settings.manage'],
                ],
            ],
            [
                'key' => 'hot-work', 'more' => true, 'title' => 'Issue a hot work permit', 'icon' => 'flame', 'permission' => 'alert.view',
                'intro' => 'Welding, cutting or soldering in a lab, and the fire watch after it.',
                'pages' => ['admin.hot-work'],
                'steps' => [
                    ['text' => 'Before anyone welds, cuts or solders, open Hot work permits, choose the room, the work, who does it and when, and tick each precaution. All four must be in place before Issue permit works. Print the permit and keep it at the work area.', 'route' => 'admin.hot-work', 'link' => 'Open Hot work permits', 'spot' => 'hot-work-issue', 'routePermission' => 'alert.acknowledge'],
                    ['text' => 'During the work and the fire watch, alerts from that room still go out as normal. The alert shows that hot work was going on, so whoever answers knows what they may find. Check the room before closing it as a false alarm.', 'route' => 'admin.alerts', 'link' => 'Open Alerts'],
                    ['text' => 'When the work stops, click Work finished. Someone then watches the area for smoke or smouldering for the fire watch time; Home shows it until then. Afterwards, check the area once more and click Area is safe, sign off.', 'route' => 'admin.hot-work', 'link' => 'Open Hot work permits', 'spot' => 'hot-work-now'],
                ],
            ],
            [
                'key' => 'handover', 'more' => true, 'title' => 'Hand over to the next shift', 'icon' => 'clipboard-list', 'permission' => 'alert.view',
                'intro' => 'What the next shift needs to know, made for you when a shift ends.',
                'pages' => ['admin.shift-handovers'],
                'steps' => [
                    ['text' => 'A few minutes after each shift in the Duty roster ends, a handover sheet is made by itself: who was on duty, every alert on the shift and who answered it, the alerts still open, sensors that are offline or may go offline soon, fire equipment due for a check and open repairs. Background checks must be running (php artisan schedule:work).', 'route' => 'admin.shift-handovers', 'link' => 'Open Shift handover', 'spot' => 'handover-list'],
                    ['text' => 'Before you leave, write anything else the next shift should know under Notes for the next shift and click Save notes. Your notes are kept when the sheet is made again at the end of the shift.', 'route' => 'admin.shift-handovers', 'link' => 'Open Shift handover', 'spot' => 'handover-notes'],
                    ['text' => 'To hand over early, click Make handover now: it covers the shift so far. PDF makes a copy to print and sign. Home shows the latest handover for a few hours after a shift ends.', 'route' => 'admin.shift-handovers', 'link' => 'Open Shift handover', 'spot' => 'handover-make', 'routePermission' => 'alert.acknowledge'],
                ],
            ],
            [
                'key' => 'roll-call', 'more' => true, 'title' => 'Run a roll call at the assembly point', 'icon' => 'user-round-check', 'permission' => 'alert.view',
                'intro' => 'Knowing who got out safely and who still needs help.',
                'pages' => ['admin.roll-call'],
                'steps' => [
                    ['text' => 'Each building needs an assembly point. In Roll call, type where people gather, for example Car park A, and click Save assembly point.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'roll-call-building', 'permission' => 'settings.manage'],
                    ['text' => 'Click QR poster, print it and put it up at the assembly point. For phones to open the code, start the server with php artisan serve --host=0.0.0.0 and open the poster from your computer\'s network address instead of 127.0.0.1.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'roll-call-poster'],
                    ['text' => 'Click Door QR codes, then Print this door for one room or Print all, and stick each sheet next to its lab door. People scan it to sign in when they go in and again to sign out when they leave.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'door-codes'],
                    ['text' => 'Click Door safety signs for one A4 sign per lab door: what to do in a fire in English, Malay and Chinese, a floor plan marking you are here and the nearest exits, the assembly point, which extinguisher to use on that room\'s contents, any chemicals there that must be kept apart, and the room\'s sign-in QR code. Each room\'s 3D page has a link to print just its own sign. Reprint after you move exits or chemicals.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'safety-signs'],
                    ['text' => 'Click Lobby screen and open that link on a TV in the building lobby, full screen (F11). It needs no login. Normally it shows every room and All clear; in a fire it turns red and shows where the fire is, which emergency exit to use and which to avoid, where to gather and how many people have checked in. It updates every few seconds.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'lobby-screen'],
                    ['text' => 'Click Fire brigade info and print the poster for the building entrance. When the fire brigade scans it, their phones show which rooms must not be fought with water (gas cylinders, chemicals, powered equipment), the extinguishers in each room, the exits and the assembly point. During a fire alarm it also shows where the fire is, who is still signed in to a lab and the duty staff\'s phone numbers; names and numbers are hidden at other times. Printed copy (PDF) on the poster page is a copy to hand over at a BOMBA inspection.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'fire-brigade'],
                    ['text' => 'A fire alert for flame, high temperature or heavy smoke starts the roll call by itself. For a drill, click Start roll call.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'roll-call-start'],
                    ['text' => 'People scan the code, type their name and tap I am safe or I need help. No app or sign-in is needed, and the page is in English, Malay and Chinese.'],
                    ['text' => 'The board updates by itself: who is safe, who needs help and which room they were in, and who is on duty but has not checked in. Call those people first.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'roll-call-building'],
                    ['text' => 'During a roll call, anyone still signed in to a lab who has not reached the assembly point is listed first, with the room they are in. Their door page also tells them to leave.', 'route' => 'admin.roll-call', 'link' => 'Open Roll call', 'spot' => 'roll-call-building'],
                    ['text' => 'Click End roll call when everyone is accounted for. Resolving the fire alert also ends it, unless someone still needs help. The result also appears in the alert\'s incident report.'],
                ],
            ],
            [
                'key' => 'fire-checks', 'more' => true, 'title' => 'Do the monthly fire safety checks', 'icon' => 'clipboard-check', 'permission' => 'asset.manage',
                'intro' => 'Keeping extinguishers in order and the lab ready for a BOMBA inspection.',
                'pages' => ['admin.fire-safety', 'admin.room-risk'],
                'steps' => [
                    ['text' => 'Once a month, open Fire safety checks and click Check now next to each extinguisher, fire blanket or other piece of fire safety equipment.', 'route' => 'admin.fire-safety', 'link' => 'Open Fire safety checks', 'spot' => 'fire-equipment'],
                    ['text' => 'Everything starts ticked. Untick anything that is not right, enter the next service date printed on the extinguisher tag, and click Save check.', 'route' => 'admin.fire-safety', 'link' => 'Open Fire safety checks', 'spot' => 'fire-equipment'],
                    ['text' => 'The score at the top shows how ready the lab is for a BOMBA inspection: equipment in every watched room, monthly checks, service dates, sensor calibration, sensors reporting and a fire drill in the last 12 months. It is a guide, not an official certificate.', 'route' => 'admin.fire-safety', 'link' => 'Open Fire safety checks', 'spot' => 'fire-score'],
                    ['text' => 'To fix lists what is pulling the score down, with a button to sort out each one.', 'route' => 'admin.fire-safety', 'link' => 'Open Fire safety checks', 'spot' => 'fire-todo'],
                    ['text' => 'Before an inspection, click BOMBA checklist (PDF) for a printable summary with space for the safety officer and the BOMBA officer to sign.', 'route' => 'admin.fire-safety', 'link' => 'Open Fire safety checks', 'spot' => 'fire-pdf'],
                    ['text' => 'Room risk, under Places, scores every room from 0 to 100 for fire risk: what is in it, its alerts in the last 90 days, false alarms, whether its sensors are reporting, its fire equipment, its equipment value and recent hot work. Do these first lists the biggest parts of the scores with what to do about each; open a room to see every part. Home lists the rooms at high risk.', 'route' => 'admin.room-risk', 'link' => 'Open Room risk', 'spot' => 'room-risk-fixes'],
                    ['text' => 'Equipment shows up here when its kind is a Safety Equipment type in All equipment.', 'route' => 'admin.assets', 'link' => 'Open All equipment'],
                ],
            ],
        ];
    }

    /**
     * Words that appear on alerts, and the questions new users ask most.
     *
     * @return array{terms: list<array{0: string, 1: string}>, questions: list<array{0: string, 1: string}>}
     */
    public static function faq(string $language = 'en'): array
    {
        if ($language !== 'en') {
            // Terms are the labels shown on alerts, so they stay in English; their meaning is translated.
            $faq = self::faq();

            return [
                'terms' => array_map(fn ($pair) => [$pair[0], self::text($pair[1], $language)], $faq['terms']),
                'questions' => array_map(fn ($pair) => [self::text($pair[0], $language), self::text($pair[1], $language)], $faq['questions']),
            ];
        }

        return [
            'terms' => [
                ['Critical', 'A flame was detected. Act straight away.'],
                ['High', 'Heat or smoke has passed the alarm level set for that sensor.'],
                ['Warning', 'Heat or smoke is climbing fast but is still below the alarm level. It turns into a full alert if it keeps rising, and closes itself once readings stay normal for 5 minutes.'],
                ['New', 'Nobody has responded to the alert yet.'],
                ['Acknowledged', 'Someone is dealing with it.'],
                ['Resolved', 'The alert is closed. The alert says how it ended: Resolved (handled), False Alarm (nothing was wrong), Escalated (a warning that turned into a full alert), Cleared (a warning that settled on its own) or System Restored (an offline sensor started reporting again).'],
                ['Sensor Offline', 'The sensor has stopped reporting, so the room is not being watched. Check its power and Wi-Fi.'],
                ['Simulation', 'Data from drills and Demo mode. It never pops up or counts as a live alert. The Device simulator is different: its readings and alerts are real.'],
            ],
            'questions' => [
                ['What happens if nobody responds?', 'After 2 minutes without an acknowledgement, the alert is sent again on Telegram to the escalation contacts and to whoever is on duty.'],
                ['Who is told about an alert?', 'Everyone on the Telegram list (people linked to a staff member only during their duty shift) and staff signed in to the mobile app.'],
                ['Can duty staff close an alert?', 'Yes. In the mobile app they open More, then Current alert, press I\'m responding and, once the room is safe, close it as Resolved or False Alarm with a note saying how it ended. Administrators can still close alerts here on the web.'],
                ['Why does a sensor show as offline?', 'It has not reported for a while. Offline sensors are only noticed while background checks are running; Settings and the Device simulator show a warning when they are not.'],
                ['A page someone mentioned is missing from my menu.', 'The menu only shows the pages your role allows. Ask an administrator to change your role profile in People & access.'],
            ],
        ];
    }

    private static function allowed(User $user, string|array $permission): bool
    {
        foreach ((array) $permission as $name) {
            if ($user->hasPermission($name)) {
                return true;
            }
        }

        return false;
    }
}
