<?php

use App\Http\Controllers\Api\V1\Mobile\AuthController;
use App\Http\Controllers\Api\V1\Mobile\ScanEventController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/mobile')->name('mobile.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');

    Route::middleware(['auth:sanctum', 'ability:mobile:scan', 'active', 'throttle:scan'])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/events', [ScanEventController::class, 'index'])->name('events');
        Route::post('/events/{event}/device', [ScanEventController::class, 'assign'])->name('events.device');
        Route::get('/events/{event}/guests', [ScanEventController::class, 'guests'])->name('events.guests');
        Route::post('/events/{event}/sync', [ScanEventController::class, 'sync'])->name('events.sync');
    });
});
