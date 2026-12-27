<?php

use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Web\AccessRequestController;
use App\Http\Controllers\Web\AdminLoginController;
use App\Http\Controllers\Web\AuditExportController;
use App\Http\Controllers\Web\BuildingSetupController;
use App\Http\Controllers\Web\DoorController;
use App\Http\Controllers\Web\FireBrigadeController;
use App\Http\Controllers\Web\FireSafetyReportController;
use App\Http\Controllers\Web\HotWorkPermitController;
use App\Http\Controllers\Web\IncidentReportController;
use App\Http\Controllers\Web\InvitationController;
use App\Http\Controllers\Web\LobbyController;
use App\Http\Controllers\Web\LossClaimController;
use App\Http\Controllers\Web\MobileRoomThreeDController;
use App\Http\Controllers\Web\MusterController;
use App\Http\Controllers\Web\PasswordResetController;
use App\Http\Controllers\Web\ShiftHandoverReportController;
use App\Http\Controllers\Web\VoiceCallController;
use App\Models\Area;
use App\Models\Building;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Services\GlobalSearch;
use App\Support\HelpGuide;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/login');

Route::get('/request-access', [AccessRequestController::class, 'create'])->name('access-request.create');
Route::post('/request-access', [AccessRequestController::class, 'store'])->middleware('throttle:3,60,access-request')->name('access-request.store');
Route::view('/request-access/submitted', 'auth.request-access-submitted')->name('access-request.submitted');

Route::view('/activate-account/complete', 'auth.activation-complete')->name('invitation.complete');
Route::get('/activate-account/{token}', [InvitationController::class, 'create'])->name('invitation.create');
Route::post('/activate-account/{token}', [InvitationController::class, 'store'])->name('invitation.store');

// Forgot password: the sign-in page (and the app) link here; the email links to the reset page. Each limit has its
// own name so it does not share a counter with sign-in: someone locked out after wrong passwords can still ask for a link.
Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'store'])->middleware('throttle:5,10,password-email')->name('password.email');
Route::view('/reset-password/done', 'auth.password-reset-done')->name('password.done');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:10,10,password-update')->name('password.update');

// The assembly point's QR code opens this page; people answer without signing in.
Route::get('/muster/{token}', [MusterController::class, 'show'])->middleware('throttle:240,1,muster-view')->name('muster.show');
Route::post('/muster/{token}', [MusterController::class, 'store'])->middleware('throttle:120,1,muster-answer')->name('muster.store');
// The AI call (like BossBuddy's /call): a signed link from Telegram, the alert page or the app; no login.
Route::get('/call', [VoiceCallController::class, 'show'])->middleware('throttle:60,1,call-view')->name('call.show');
Route::get('/door/{token}', [DoorController::class, 'show'])->middleware('throttle:240,1,door-view')->name('door.show');
Route::post('/door/{token}', [DoorController::class, 'signIn'])->middleware('throttle:120,1,door-answer')->name('door.sign-in');
Route::get('/door/{token}/login', [DoorController::class, 'login'])->middleware('throttle:240,1,door-view')->name('door.login');
Route::post('/door/{token}/switch', [DoorController::class, 'switchUser'])->middleware('throttle:120,1,door-answer')->name('door.switch');
Route::post('/door/{token}/out', [DoorController::class, 'signOut'])->middleware('throttle:120,1,door-answer')->name('door.sign-out');
Route::get('/lobby/{building}', [LobbyController::class, 'show'])->middleware(['signed:relative', 'throttle:120,1,lobby'])->name('lobby.show');
Route::get('/m/rooms/{room}/3d', [MobileRoomThreeDController::class, 'show'])->middleware(['signed:relative', 'throttle:120,1,mobile-3d'])->name('mobile.room-3d');
Route::get('/bomba/{building}', [FireBrigadeController::class, 'show'])->middleware(['signed:relative', 'throttle:120,1,fire-brigade'])->name('fire-brigade.show');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
    Route::post('/login', [AdminLoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::get('/dashboard', function () {
            return view('admin.dashboard');
        })->middleware('permission:dashboard.view')->name('dashboard');
        Route::get('/sensor-nodes', function () {
            return view('admin.sensor-nodes');
        })->middleware('permission:sensor.manage')->name('sensor-nodes');
        Route::get('/sensor-nodes/{sensorNode}/history', fn (SensorNode $sensorNode) => view('admin.sensor-history', compact('sensorNode')))->middleware('permission:dashboard.view')->name('sensor-nodes.history');
        Route::get('/assets', function () {
            return view('admin.assets');
        })->middleware('permission:asset.manage')->name('assets');
        Route::get('/alerts', fn () => view('admin.alerts'))->middleware('permission:alert.view')->name('alerts');
        Route::get('/alerts/{alert}/incident-report', IncidentReportController::class)->middleware('permission:alert.view')->name('alerts.incident-report');
        Route::get('/duty-roster', fn () => view('admin.duty-roster'))->middleware('permission:roster.manage')->name('duty-roster');
        Route::get('/users', fn () => view('admin.users'))->middleware('permission:user.manage')->name('users');
        Route::get('/access-requests', fn () => view('admin.access-requests'))->middleware('permission:user.manage')->name('access-requests');
        // The three logs now live on their own pages; old links still land on the right one.
        Route::get('/notification-logs', fn (Request $request) => redirect()->route(match ($request->query('logView')) {
            'audit' => 'admin.activity-log',
            'sensor-health' => 'admin.reports.sensor-health',
            default => 'admin.notifications.sent',
        }))->middleware('permission:audit.view')->name('notification-logs');
        Route::get('/audit/export/csv', [AuditExportController::class, 'csv'])->middleware('permission:audit.view')->name('audit.export.csv');
        Route::get('/sensor-health/export/csv', [ReportController::class, 'sensorHealthCsv'])->middleware('permission:report.export')->name('sensor-health.export.csv');
        Route::get('/reports', fn () => view('admin.reports'))->middleware('permission:report.export')->name('reports');
        Route::get('/reports/export/pdf', [ReportController::class, 'pdf'])->middleware('permission:report.export')->name('reports.export.pdf');
        Route::get('/reports/export/excel', [ReportController::class, 'excel'])->middleware('permission:report.export')->name('reports.export.excel');
        Route::get('/reports/export/alerts', [ReportController::class, 'alertsCsv'])->middleware('permission:report.export')->name('reports.export.alerts');
        Route::get('/reports/export/response-times', [ReportController::class, 'responseTimesCsv'])->middleware('permission:report.export')->name('reports.export.response-times');
        Route::get('/settings', fn () => view('admin.settings'))->middleware('permission:settings.manage')->name('settings');
        Route::get('/system-check', fn () => view('admin.system-check'))->middleware('permission:settings.manage')->name('system-check');
        Route::get('/operations', function (Request $request) {
            // Every tab has moved to its own page; old links still land on the right one.
            $moved = ['asset-types' => 'admin.equipment-kinds', 'maintenance' => 'admin.repairs', 'recipients' => 'admin.notifications', 'scheduled-reports' => 'admin.reports.scheduled'];

            // Buildings and rooms are now set up on Places and each building's own page.
            return redirect()->route($moved[$request->query('tab')] ?? 'admin.places');
        })->middleware('permission:settings.manage')->name('operations');
        Route::get('/places', fn () => view('admin.places'))->name('places');
        Route::get('/equipment-kinds', fn () => view('admin.equipment-kinds'))->middleware('permission:settings.manage')->name('equipment-kinds');
        Route::get('/repairs', fn () => view('admin.repairs'))->middleware('permission:settings.manage')->name('repairs');
        Route::get('/roll-call', fn () => view('admin.roll-call'))->middleware('permission:alert.view')->name('roll-call');
        Route::get('/room-risk', fn () => view('admin.room-risk'))->middleware('permission:asset.manage')->name('room-risk');
        Route::get('/threshold-trial', fn () => view('admin.threshold-tuning'))->middleware('permission:sensor.manage')->name('threshold-trial');
        Route::get('/demo', fn () => view('admin.demo-mode'))->middleware('permission:sensor.manage')->name('demo');
        Route::get('/hot-work', fn () => view('admin.hot-work-permits'))->middleware('permission:alert.view')->name('hot-work');
        Route::get('/hot-work/{permit}/pdf', HotWorkPermitController::class)->middleware('permission:alert.view')->name('hot-work.pdf');
        Route::get('/shift-handover', fn () => view('admin.shift-handovers'))->middleware('permission:alert.view')->name('shift-handovers');
        Route::get('/shift-handover/{handover}/pdf', ShiftHandoverReportController::class)->middleware('permission:alert.view')->name('shift-handovers.pdf');
        Route::get('/roll-call/{building}/fire-brigade', [FireBrigadeController::class, 'poster'])->middleware('permission:alert.view')->name('fire-brigade.poster');
        Route::get('/roll-call/{building}/fire-brigade.pdf', [FireBrigadeController::class, 'pdf'])->middleware('permission:alert.view')->name('fire-brigade.pdf');
        Route::get('/roll-call/{point}/poster', [MusterController::class, 'poster'])->middleware('permission:alert.view')->name('roll-call.poster');
        Route::get('/roll-call/{building}/door-codes', [DoorController::class, 'posters'])->middleware('permission:alert.view')->name('roll-call.door-codes');
        Route::get('/roll-call/{building}/safety-signs', [DoorController::class, 'safetySigns'])->middleware('permission:alert.view')->name('roll-call.safety-signs');
        Route::get('/my-safety', fn () => view('admin.my-safety'))->middleware('permission:safety.respond')->name('my-safety');
        Route::get('/my-classes', fn () => view('admin.my-classes'))->middleware('permission:admin.access')->name('my-classes');
        Route::get('/classes', fn () => view('admin.classes'))->middleware('permission:class.manage')->name('classes');
        Route::get('/claims', fn () => view('admin.loss-claims'))->middleware('permission:claim.manage')->name('claims');
        Route::get('/claims/{claim}/purchase-list.xlsx', [LossClaimController::class, 'purchaseList'])->middleware('permission:claim.manage')->name('claims.purchase-list');
        Route::get('/claims/{claim}/claim.pdf', [LossClaimController::class, 'pdf'])->middleware('permission:claim.manage')->name('claims.pdf');
        Route::get('/claims/{claim}/claim-pack.zip', [LossClaimController::class, 'pack'])->middleware('permission:claim.manage')->name('claims.pack');
        Route::get('/fire-safety', fn () => view('admin.fire-safety'))->middleware('permission:asset.manage')->name('fire-safety');
        Route::get('/fire-safety/checklist', FireSafetyReportController::class)->middleware('permission:asset.manage')->name('fire-safety.pdf');
        Route::get('/drills', fn () => view('admin.drills'))->middleware('permission:drill.view')->name('drills');
        Route::get('/notifications', fn () => view('admin.notifications'))->middleware('permission:settings.manage')->name('notifications');
        Route::get('/notifications/sent', fn () => view('admin.log-page', ['page' => 'notifications']))->middleware('permission:audit.view')->name('notifications.sent');
        Route::get('/reports/scheduled', fn () => view('admin.scheduled-reports'))->middleware('permission:settings.manage')->name('reports.scheduled');
        Route::get('/reports/sensor-health', fn () => view('admin.log-page', ['page' => 'sensor-health']))->middleware('permission:audit.view')->name('reports.sensor-health');
        Route::get('/activity-log', fn () => view('admin.log-page', ['page' => 'audit']))->middleware('permission:audit.view')->name('activity-log');
        Route::get('/setup', [BuildingSetupController::class, 'index'])->middleware('permission:settings.manage')->name('setup');
        Route::get('/buildings/{building}/setup', [BuildingSetupController::class, 'show'])->middleware('permission:settings.manage')->name('buildings.setup');
        Route::get('/areas/{area}/twin', fn (Area $area) => view('admin.area-digital-twin', compact('area')))->name('areas.twin');
        Route::get('/buildings/{building}/twin', fn (Building $building) => view('admin.building-digital-twin', compact('building')))->name('buildings.twin');
        Route::get('/buildings/{building}/floor-plans/import', fn (Building $building) => view('admin.building-floor-plan-importer', compact('building')))->middleware('permission:settings.manage')->name('buildings.floor-plans.import');
        Route::get('/buildings/{building}/rooms/{room}/3d', fn (Building $building, Area $room) => view('admin.room-three-d-twin', compact('building', 'room')))->name('buildings.rooms.twin-3d');
        Route::get('/areas/{area}/twin/builder', fn (Area $area) => view('admin.area-twin-builder', compact('area')))->middleware('permission:settings.manage')->name('areas.twin.builder');
        Route::get('/safety-drills/{drill}/scorecard', fn (SafetyDrill $drill) => view('admin.safety-drill-scorecard', compact('drill')))->middleware('permission:drill.view')->name('safety-drills.scorecard');
        Route::get('/device-simulator', fn () => view('admin.device-simulator'))->middleware('permission:sensor.manage')->name('device-simulator');
        Route::redirect('/demo-simulator', '/admin/device-simulator');
        Route::get('/profile', fn () => view('admin.profile'))->name('profile');
        // Language and personal details, for anyone signed in. /settings is the lab manager's system settings.
        Route::get('/my-settings', fn () => view('admin.my-settings'))->name('my-settings');
        Route::get('/search', fn (Request $request, GlobalSearch $search) => response()->json(['groups' => $search->search($request->user(), (string) $request->query('q', ''), $request)]))->middleware('throttle:120,1')->name('search');
        Route::get('/help', function (Request $request) {
            // The chosen language is remembered for a year so the ? button opens the guide in it too.
            $language = HelpGuide::language($request);

            return response()->view('admin.help', compact('language'))->withCookie(cookie('help_lang', $language, 60 * 24 * 365));
        })->name('help');
    });
});
