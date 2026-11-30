<?php

use App\Http\Controllers\BlueprintMediaController;
use App\Http\Controllers\DashboardReportController;
use App\Http\Controllers\InspectionMediaController;
use App\Livewire\Dashboard;
use Illuminate\Support\Facades\Route;

// Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified', 'permission:dashboard.view'])->group(function () {
    Route::livewire('/', Dashboard::class)->name('home');
    Route::livewire('dashboard', Dashboard::class)->name('dashboard');
    Route::get('dashboard/report', DashboardReportController::class)->name('dashboard.report');
});

Route::middleware(['auth', 'verified', 'permission:users.view'])->group(function () {
    Route::livewire('users', 'pages::users.index')->name('users.index');
});

Route::middleware(['auth', 'verified', 'permission:extinguishers.view'])->group(function () {
    Route::livewire('extinguishers', 'pages::extinguishers.index')->name('extinguishers.management');
});

Route::middleware(['auth', 'verified', 'permission:buildings.view'])->group(function () {
    Route::livewire('buildings', 'pages::buildings.index')->name('buildings.management');
});

Route::middleware(['auth', 'verified', 'permission:floors.view'])->group(function () {
    Route::livewire('floors', 'pages::floors.index')->name('floors.management');
    Route::livewire('floors/{floor}/blueprint', 'pages::floors.show')->name('floors.blueprint');
});

Route::middleware(['auth', 'verified', 'permission:blueprints.view'])->group(function () {
    Route::get('blueprints/{blueprint}/file', BlueprintMediaController::class)->name('blueprints.file');
});

Route::middleware(['auth', 'verified', 'permission:placements.view'])->group(function () {
    Route::livewire('placements', 'pages::placements.index')->name('placements.management');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('inspections', 'pages::inspections.index')->name('inspections.index');
    Route::get('inspections/{inspection}/media/{media}', InspectionMediaController::class)->name('inspections.media');
});

Route::middleware(['auth', 'verified', 'permission:audit.view'])->group(function () {
    Route::livewire('audit', 'pages::audit.index')->name('audit.index');
});

require __DIR__.'/settings.php';
