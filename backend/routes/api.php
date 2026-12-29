<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthenticationController;
use App\Http\Controllers\Api\DeviceIngestionController;
use App\Http\Controllers\Api\DigitalTwinController;
use App\Http\Controllers\Api\DutyRosterController;
use App\Http\Controllers\Api\EmergencyController;
use App\Http\Controllers\Api\FireSafetyController;
use App\Http\Controllers\Api\FloorPlanController;
use App\Http\Controllers\Api\FloorPlanZoneController;
use App\Http\Controllers\Api\HotWorkController;
use App\Http\Controllers\Api\IncidentReplayController;
use App\Http\Controllers\Api\MaintenanceTicketController;
use App\Http\Controllers\Api\MonitoringController;
use App\Http\Controllers\Api\MyDayController;
use App\Http\Controllers\Api\NotificationRecipientController;
use App\Http\Controllers\Api\PersonnelController;
use App\Http\Controllers\Api\PushDeviceController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RollCallController;
use App\Http\Controllers\Api\RoomRiskController;
use App\Http\Controllers\Api\SafetyDrillController;
use App\Http\Controllers\Api\SafetyDrillTaskController;
use App\Http\Controllers\Api\ScheduledReportController;
use App\Http\Controllers\Api\SensorHistoryController;
use App\Http\Controllers\Api\SensorNodeController;
use App\Http\Controllers\Api\ShiftHandoverController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\Web\VoiceCallController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthenticationController::class, 'login'])->middleware('throttle:login');
// Each call checks a hashed device key, so a flood from one address is cut off. A node sends at most ~40 a minute.
Route::middleware('throttle:240,1,device')->group(function (): void {
    Route::post('/device/readings', [DeviceIngestionController::class, 'store']);
    Route::post('/device/heartbeat', [DeviceIngestionController::class, 'heartbeat']);
    Route::get('/device/configuration', [DeviceIngestionController::class, 'configuration']);
});
Route::post('/telegram/webhook/{setting}', TelegramWebhookController::class);
// One turn of the AI call. The signed call token in the form is the login; each turn may run the AI.
Route::post('/call/turn', [VoiceCallController::class, 'turn'])->middleware('throttle:30,1,call-turn')->name('call.turn');

Route::middleware(['auth:sanctum', 'active.api'])->group(function (): void {
    Route::get('/user', [AuthenticationController::class, 'user']);
    Route::get('/me', [AuthenticationController::class, 'user']);
    Route::put('/user', [AuthenticationController::class, 'updateProfile']);
    Route::put('/user/password', [AuthenticationController::class, 'updatePassword']);
    Route::post('/logout', [AuthenticationController::class, 'logout']);
    Route::get('/assets', [AssetController::class, 'index'])->middleware('permission:dashboard.view');
    Route::get('/assets/{asset}', [AssetController::class, 'show'])->middleware('permission:dashboard.view');
    Route::get('/areas', [DigitalTwinController::class, 'index']);
    Route::get('/areas/{area}/digital-twin', [DigitalTwinController::class, 'show']);
    Route::get('/sensor-nodes', [SensorNodeController::class, 'index'])->middleware('permission:dashboard.view');
    Route::get('/sensor-nodes/{sensorNode}', [SensorNodeController::class, 'show'])->middleware('permission:dashboard.view');
    Route::get('/duty-rosters', [DutyRosterController::class, 'index'])->middleware('permission:dashboard.view');
    Route::get('/duty-rosters/on-duty', [DutyRosterController::class, 'onDuty'])->middleware('permission:dashboard.view');
    Route::post('/duty-rosters/{dutyRoster}/clock-in', [DutyRosterController::class, 'clockIn'])->middleware('permission:dashboard.view');
    Route::post('/duty-rosters/{dutyRoster}/clock-out', [DutyRosterController::class, 'clockOut'])->middleware('permission:dashboard.view');
    Route::get('/personnel', [PersonnelController::class, 'index'])->middleware('permission:dashboard.view');
    Route::get('/reports/summary', [ReportController::class, 'summary'])->middleware('permission:dashboard.view');
    // Everyone registers their own phone, students too: a fire has to reach them all.
    Route::post('/push-devices', [PushDeviceController::class, 'store']);
    Route::delete('/push-devices/{pushDevice}', [PushDeviceController::class, 'destroy']);
    Route::get('/safety-drills', [SafetyDrillController::class, 'index'])->middleware('permission:drill.view');
    Route::get('/safety-drills/assigned', [SafetyDrillController::class, 'assigned'])->middleware('permission:drill.respond');
    Route::get('/safety-drills/{safetyDrill}', [SafetyDrillController::class, 'show']);
    Route::patch('/safety-drill-tasks/{safetyDrillTask}', [SafetyDrillTaskController::class, 'update'])->middleware('permission:drill.respond');

    Route::middleware('admin')->group(function (): void {
        Route::post('/safety-drills', [SafetyDrillController::class, 'store'])->middleware('permission:drill.manage');
        Route::post('/safety-drills/{safetyDrill}/ready', [SafetyDrillController::class, 'markReady'])->middleware('permission:drill.manage');
        Route::post('/safety-drills/{safetyDrill}/start', [SafetyDrillController::class, 'start'])->middleware('permission:drill.manage');
        Route::post('/safety-drills/{safetyDrill}/complete', [SafetyDrillController::class, 'complete'])->middleware('permission:drill.manage');
        Route::post('/safety-drills/{safetyDrill}/cancel', [SafetyDrillController::class, 'cancel'])->middleware('permission:drill.manage');
        Route::post('/safety-drill-tasks/{safetyDrillTask}/assign', [SafetyDrillTaskController::class, 'assign'])->middleware('permission:drill.manage');
        Route::apiResource('scheduled-reports', ScheduledReportController::class)->except(['show'])->middleware('permission:settings.manage');
        Route::apiResource('notification-recipients', NotificationRecipientController::class)->except(['show'])->middleware('permission:settings.manage');
        Route::get('/maintenance-tickets', [MaintenanceTicketController::class, 'index'])->middleware('permission:settings.manage');
        Route::post('/maintenance-tickets', [MaintenanceTicketController::class, 'store'])->middleware('permission:settings.manage');
        Route::put('/maintenance-tickets/{maintenanceTicket}', [MaintenanceTicketController::class, 'update'])->middleware('permission:settings.manage');
        Route::delete('/maintenance-tickets/{maintenanceTicket}', [MaintenanceTicketController::class, 'destroy'])->middleware('permission:settings.manage');
        Route::apiResource('floor-plans', FloorPlanController::class)->except(['show'])->middleware('permission:settings.manage');
        Route::post('/floor-plans/{floorPlan}/zones', [FloorPlanZoneController::class, 'store'])->middleware('permission:settings.manage');
        Route::put('/floor-plan-zones/{floorPlanZone}', [FloorPlanZoneController::class, 'update'])->middleware('permission:settings.manage');
        Route::delete('/floor-plan-zones/{floorPlanZone}', [FloorPlanZoneController::class, 'destroy'])->middleware('permission:settings.manage');
        Route::apiResource('assets', AssetController::class)->only(['store', 'update', 'destroy'])->middleware('permission:asset.manage');
        Route::apiResource('sensor-nodes', SensorNodeController::class)->only(['store', 'update', 'destroy'])->middleware('permission:sensor.manage');
        Route::put('/sensor-nodes/{sensorNode}/thresholds', [SensorNodeController::class, 'thresholds'])->middleware('permission:sensor.manage');
        Route::apiResource('duty-rosters', DutyRosterController::class)->only(['store', 'update', 'destroy'])->middleware('permission:roster.manage');
        Route::post('/duty-rosters/{dutyRoster}/substitute', [DutyRosterController::class, 'substitute'])->middleware('permission:roster.manage');
        Route::get('/reports/export/excel', [ReportController::class, 'excel'])->middleware('permission:report.export');
        Route::get('/reports/export/alerts', [ReportController::class, 'alertsCsv'])->middleware('permission:report.export');
        Route::get('/reports/export/pdf', [ReportController::class, 'pdf'])->middleware('permission:report.export');
        Route::get('/reports/duty.csv', [ReportController::class, 'dutyCsv'])->middleware('permission:report.export');
        Route::get('/reports/duty.pdf', [ReportController::class, 'dutyPdf'])->middleware('permission:report.export');
        Route::get('/reports/sensor-health.csv', [ReportController::class, 'sensorHealthCsv'])->middleware('permission:report.export');
    });
    Route::get('/alerts', [AlertController::class, 'index'])->middleware('permission:alert.view');
    Route::get('/alerts/{alertEvent}', [AlertController::class, 'show'])->middleware('permission:alert.view');
    Route::get('/alerts/{alertEvent}/replay', [IncidentReplayController::class, 'show'])->middleware('permission:alert.view');
    Route::post('/alerts/{alertEvent}/acknowledgements', [AlertController::class, 'acknowledge'])->middleware('permission:alert.acknowledge');
    // The AI call: a voice call link about this alert, and "Call Bomba" (SafeLab AI reports the fire to the brigade contact).
    Route::get('/alerts/{alertEvent}/call-link', [AlertController::class, 'callLink'])->middleware('permission:alert.view');
    Route::post('/alerts/{alertEvent}/brigade-call', [AlertController::class, 'callBrigade'])->middleware(['permission:alert.acknowledge', 'throttle:6,1,brigade-call']);
    Route::patch('/alerts/{alertEvent}/remarks', [AlertController::class, 'updateRemarks'])->middleware('permission:alert.acknowledge');
    // Duty staff close alerts from the phone too, so this sits outside the admin-only group.
    Route::post('/alerts/{alertEvent}/resolve', [AlertController::class, 'resolve'])->middleware('permission:alert.resolve');
    // Same permissions as the web pages: anyone who sees alerts can read these, responders can change them.
    Route::get('/hot-work', [HotWorkController::class, 'index'])->middleware('permission:alert.view');
    Route::post('/hot-work/{permit}/sign-off', [HotWorkController::class, 'signOff'])->middleware('permission:alert.acknowledge');
    Route::get('/shift-handovers/latest', [ShiftHandoverController::class, 'latest'])->middleware('permission:alert.view');
    Route::put('/shift-handovers/{handover}/notes', [ShiftHandoverController::class, 'updateNotes'])->middleware('permission:alert.acknowledge');
    Route::get('/roll-calls', [RollCallController::class, 'index'])->middleware('permission:alert.view');
    Route::post('/muster-points/{point}/roll-calls', [RollCallController::class, 'start'])->middleware('permission:alert.acknowledge');
    Route::post('/roll-calls/{rollCall}/end', [RollCallController::class, 'end'])->middleware('permission:alert.acknowledge');
    Route::post('/roll-calls/{rollCall}/assembly-point', [RollCallController::class, 'assemblyPoint'])->middleware('permission:alert.acknowledge');
    // Lecturers tick off people they see at the assembly point; their tick counts more than the person's own word.
    Route::post('/roll-calls/{rollCall}/people/{person}/confirm', [RollCallController::class, 'confirm'])->middleware('permission:alert.acknowledge');
    Route::delete('/roll-calls/{rollCall}/people/{person}/confirm', [RollCallController::class, 'unconfirm'])->middleware('permission:alert.acknowledge');
    Route::post('/roll-calls/{rollCall}/classes/{labClass}/confirm', [RollCallController::class, 'confirmClass'])->middleware('permission:alert.acknowledge');
    // Everyone's own alarm: it rings until they say they are safe or ask for help.
    Route::middleware('permission:safety.respond')->group(function (): void {
        Route::get('/emergency/alarm', [EmergencyController::class, 'alarm']);
        // What a student's phone shows while there is no fire: the same page as on the web, door sign-in included.
        Route::get('/my-day', MyDayController::class);
        Route::post('/my-day/scan', [MyDayController::class, 'scan'])->middleware('throttle:20,1,door-scan');
        Route::post('/my-day/leave', [MyDayController::class, 'leave']);
        Route::post('/emergency/safe', [EmergencyController::class, 'safe']);
        Route::post('/emergency/help', [EmergencyController::class, 'help'])->middleware('throttle:10,1,emergency-help');
        Route::post('/emergency/help/cancel', [EmergencyController::class, 'cancelHelp']);
        Route::post('/emergency/help/answers', [EmergencyController::class, 'answer']);
        Route::post('/emergency/language', [EmergencyController::class, 'language']);
    });
    Route::get('/fire-safety', [FireSafetyController::class, 'index'])->middleware('permission:asset.manage');
    Route::post('/fire-safety/{asset}/checks', [FireSafetyController::class, 'check'])->middleware('permission:asset.manage');
    Route::get('/room-risk', [RoomRiskController::class, 'index'])->middleware('permission:asset.manage');
    Route::get('/sensor-nodes/{sensorNode}/history', [SensorHistoryController::class, 'show'])->middleware('permission:dashboard.view');
    Route::get('/dashboard', [MonitoringController::class, 'dashboard'])->middleware('permission:dashboard.view');
    Route::get('/sensor-readings', [MonitoringController::class, 'readings'])->middleware('permission:dashboard.view');
});
