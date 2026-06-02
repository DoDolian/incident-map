<?php

use App\Http\Controllers\IncidentController;
use App\Http\Controllers\TickController;
use App\Models\Incident;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/incidents', function () {
    return Inertia::render('IncidentIndexMapPage', [
        'incidents' => Incident::all()
    ]);
});

Route::resource('incidents', IncidentController::class);
Route::get('/tick-forecast/{lat}/{lon}', [TickController::class, 'getForecast']);
Route::inertia('/map-popup', 'MapPopup');
