<?php

use App\Http\Controllers\SyncController;
use App\Http\Middleware\EnsureActiveDevice;
use App\Http\Middleware\ResolveDeviceToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/sync')->middleware([
    'throttle:sync',
    ResolveDeviceToken::class,
    'auth:sanctum',
    EnsureActiveDevice::class,
])->group(function (): void {
    Route::get('/device', [SyncController::class, 'device'])->name('sync.device.show');
    Route::patch('/device', [SyncController::class, 'renameDevice'])->name('sync.device.rename');
    Route::delete('/device', [SyncController::class, 'revokeDevice'])->name('sync.device.revoke');

    Route::get('/pull', [SyncController::class, 'pull'])->name('sync.pull');
    Route::post('/push', [SyncController::class, 'push'])->name('sync.push');

    Route::get('/conflicts', [SyncController::class, 'conflicts'])->name('sync.conflicts');
    Route::post('/conflicts/{conflict}', [SyncController::class, 'resolveConflict'])->name('sync.conflicts.resolve');
});
