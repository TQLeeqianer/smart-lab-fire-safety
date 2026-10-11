<?php

use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Web\AccessRequestController;
use App\Http\Controllers\Web\AdminLoginController;
use App\Http\Controllers\Web\AuditExportController;
use App\Http\Controllers\Web\InvitationController;
use App\Models\Area;
use App\Models\Building;
use App\Models\SafetyDrill;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/login');

Route::get('/request-access', [AccessRequestController::class, 'create'])->name('access-request.create');
Route::post('/request-access', [AccessRequestController::class, 'store'])->middleware('throttle:3,60')->name('access-request.store');
Route::view('/request-access/submitted', 'auth.request-access-submitted')->name('access-request.submitted');

Route::view('/activate-account/complete', 'auth.activation-complete')->name('invitation.complete');
Route::get('/activate-account/{token}', [InvitationController::class, 'create'])->name('invitation.create');
Route::post('/activate-account/{token}', [InvitationController::class, 'store'])->name('invitation.store');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
    Route::post('/login', [AdminLoginController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::get('/dashboard', function () {
            return view('admin.dashboard');
        })->middleware('permission:dashboard.view')->name('dashboard');
        Route::get('/sensor-nodes', function () {
            return view('admin.sensor-nodes');
        })->middleware('permission:sensor.manage')->name('sensor-nodes');
        Route::get('/assets', function () {
            return view('admin.assets');
        })->middleware('permission:asset.manage')->name('assets');
        Route::get('/alerts', fn () => view('admin.alerts'))->middleware('permission:alert.view')->name('alerts');
        Route::get('/duty-roster', fn () => view('admin.duty-roster'))->middleware('permission:roster.manage')->name('duty-roster');
        Route::get('/users', fn () => view('admin.users'))->middleware('permission:user.manage')->name('users');
        Route::get('/access-requests', fn () => view('admin.access-requests'))->middleware('permission:user.manage')->name('access-requests');
        Route::get('/notification-logs', fn () => view('admin.notification-logs'))->middleware('permission:audit.view')->name('notification-logs');
        Route::get('/audit/export/csv', [AuditExportController::class, 'csv'])->middleware('permission:audit.view')->name('audit.export.csv');
        Route::get('/sensor-health/export/csv', [ReportController::class, 'sensorHealthCsv'])->middleware('permission:audit.view')->name('sensor-health.export.csv');
        Route::get('/reports', fn () => view('admin.reports'))->middleware('permission:report.export')->name('reports');
        Route::get('/reports/export/pdf', [ReportController::class, 'pdf'])->middleware('permission:report.export')->name('reports.export.pdf');
        Route::get('/reports/export/excel', [ReportController::class, 'excel'])->middleware('permission:report.export')->name('reports.export.excel');
        Route::get('/settings', fn () => view('admin.settings'))->middleware('permission:settings.manage')->name('settings');
        Route::get('/operations', fn () => view('admin.operations'))->middleware('permission:settings.manage')->name('operations');
        Route::get('/areas/{area}/twin', fn (Area $area) => view('admin.area-digital-twin', compact('area')))->name('areas.twin');
        Route::get('/buildings/{building}/twin', fn (Building $building) => view('admin.building-digital-twin', compact('building')))->name('buildings.twin');
        Route::get('/areas/{area}/twin/builder', fn (Area $area) => view('admin.area-twin-builder', compact('area')))->middleware('permission:settings.manage')->name('areas.twin.builder');
        Route::get('/safety-drills/{drill}/scorecard', fn (SafetyDrill $drill) => view('admin.safety-drill-scorecard', compact('drill')))->middleware('permission:drill.view')->name('safety-drills.scorecard');
        Route::get('/demo-simulator', fn () => view('admin.demo-simulator'))->middleware('permission:sensor.manage')->name('demo-simulator');
        Route::get('/profile', fn () => view('admin.profile'))->name('profile');
    });
});
