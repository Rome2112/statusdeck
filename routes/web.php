<?php

use App\Http\Controllers\BadgeController;
use App\Http\Controllers\CheckNowController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');
Route::get('/api/status', StatusController::class)->name('status');
Route::get('/badge/{monitor}.svg', BadgeController::class)->name('badge');

Route::middleware('throttle:10,1')->group(function (): void {
    Route::post('/monitors', [MonitorController::class, 'store'])->name('monitors.store');
    Route::patch('/monitors/{monitor}', [MonitorController::class, 'update'])->name('monitors.update');
    Route::delete('/monitors/{monitor}', [MonitorController::class, 'destroy'])->name('monitors.destroy');
});

Route::post('/monitors/check', CheckNowController::class)
    ->middleware('throttle:2,1')
    ->name('monitors.check');
