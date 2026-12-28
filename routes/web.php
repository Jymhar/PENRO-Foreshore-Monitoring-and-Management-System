<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\SyncController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::livewire('/login', 'pages::auth.login')
    ->middleware('guest')
    ->name('login');

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::livewire('/dashboard', 'pages::dashboard')
    ->middleware('auth')
    ->name('dashboard');

Route::livewire('/location', 'pages::location.index')
    ->middleware('auth')
    ->name('location.index');

Route::livewire('/rental', 'pages::rental.index')
    ->middleware('auth')
    ->name('rental.index');

Route::livewire('/reports', 'pages::reports.index')
    ->middleware('auth')
    ->name('reports.index');

Route::get('/reports/export/excel', [ReportExportController::class, 'excel'])
    ->middleware('auth')
    ->name('reports.export.excel');

Route::get('/reports/export/pdf', [ReportExportController::class, 'pdf'])
    ->middleware('auth')
    ->name('reports.export.pdf');

Route::get('/reports/export/print', [ReportExportController::class, 'print'])
    ->middleware('auth')
    ->name('reports.export.print');

Route::livewire('/applications', 'pages::applications.index')
    ->middleware('auth')
    ->name('applications.index');

Route::livewire('/applications/create', 'pages::applications.form')
    ->middleware('auth')
    ->name('applications.create');

Route::livewire('/applications/{application}', 'pages::applications.show')
    ->middleware('auth')
    ->name('applications.show');

Route::livewire('/applications/{application}/edit', 'pages::applications.form')
    ->middleware('auth')
    ->name('applications.edit');

Route::post('/api/v1/sync/device/register', [SyncController::class, 'registerDevice'])
    ->middleware(['auth', 'throttle:sync'])
    ->name('sync.device.register');
