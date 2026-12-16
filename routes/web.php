<?php

use App\Http\Controllers\Auth\LogoutController;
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
