<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\TickController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/privacy', function () {
    return Inertia::render('PrivacyPolicy');
})->name('privacy');

Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register']);

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/incidents', [IncidentController::class, 'index'])->name('incidents.index');
Route::redirect('/risk-map', '/incidents');
Route::get('/statistics', [StatisticsController::class, 'index'])->name('statistics');
Route::inertia('/protection', 'TickProtection');
Route::middleware(['throttle:weather-api', 'deprecated:/api/v1/weather/tick-forecast/{lat}/{lon}'])
    ->get('/tick-forecast/{lat}/{lon}', [TickController::class, 'getForecast']);
Route::inertia('/map-popup', 'MapPopup');

Route::middleware('auth')->group(function () {
    Route::get('/incidents/create', [IncidentController::class, 'create'])->name('incidents.create');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('incidents.store');
    Route::get('/incidents/{incident}', [IncidentController::class, 'show'])->name('incidents.show');
    Route::get('/incidents/{incident}/edit', [IncidentController::class, 'edit'])->name('incidents.edit');
    Route::put('/incidents/{incident}', [IncidentController::class, 'update'])->name('incidents.update');
    Route::patch('/incidents/{incident}', [IncidentController::class, 'update']);
    Route::delete('/incidents/{incident}', [IncidentController::class, 'destroy'])->name('incidents.destroy');
});

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('dashboard');
    Route::post('/organizations', [AdminController::class, 'storeOrganization'])->name('organizations.store');
    Route::post('/invitations', [AdminController::class, 'generateInvitation'])->name('invitations.store');
    Route::delete('/staff/{id}', [AdminController::class, 'deleteStaff'])->name('staff.destroy');
    Route::post('/staff/{id}/toggle-block', [AdminController::class, 'toggleBlockStaff'])->name('staff.toggle-block');
    Route::post('/incidents/{incident}/moderate', [AdminController::class, 'moderateIncident'])->name('incidents.moderate');
});
