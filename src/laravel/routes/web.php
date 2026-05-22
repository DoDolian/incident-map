<?php

use App\Http\Controllers\IncidentController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents', function () {
    return Inertia::render('IncidentIndexMapPage', [
        'incidents' => Incident::all()
    ]);
});

Route::resource('incidents', IncidentController::class);
