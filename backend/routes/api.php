<?php

use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AssetController;
use App\Http\Controllers\Api\AuthenticationController;
use App\Http\Controllers\Api\DeviceIngestionController;
use App\Http\Controllers\Api\DutyRosterController;
use App\Http\Controllers\Api\IncidentReplayController;
use App\Http\Controllers\Api\MonitoringController;
use App\Http\Controllers\Api\PersonnelController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SensorNodeController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthenticationController::class, 'login']);
Route::post('/device/readings', [DeviceIngestionController::class, 'store']);

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/user', [AuthenticationController::class, 'user']);
    Route::get('/me', [AuthenticationController::class, 'user']);
    Route::put('/user', [AuthenticationController::class, 'updateProfile']);
    Route::post('/logout', [AuthenticationController::class, 'logout']);
    Route::middleware('admin')->group(function (): void {
        Route::apiResource('assets', AssetController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::apiResource('sensor-nodes', SensorNodeController::class)->only(['index', 'show', 'store', 'update', 'destroy']);
        Route::put('/sensor-nodes/{sensorNode}/thresholds', [SensorNodeController::class, 'thresholds']);
        Route::apiResource('duty-rosters', DutyRosterController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('/personnel', [PersonnelController::class, 'index']);
    });
    Route::get('/alerts/{alertEvent}/replay', [IncidentReplayController::class, 'show'])->middleware('permission:alert.view');
    Route::get('/alerts', [AlertController::class, 'index']);
    Route::get('/alerts/{alertEvent}', [AlertController::class, 'show']);
    Route::post('/alerts/{alertEvent}/acknowledgements', [AlertController::class, 'acknowledge']);
    Route::get('/dashboard', [MonitoringController::class, 'dashboard']);
    Route::get('/sensor-readings', [MonitoringController::class, 'readings']);
    Route::get('/reports/summary', [ReportController::class, 'summary']);
    Route::get('/reports/export/excel', [ReportController::class, 'excel']);
    Route::get('/reports/export/pdf', [ReportController::class, 'pdf']);
});
