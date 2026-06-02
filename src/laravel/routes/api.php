<?php

use App\Http\Controllers\TickController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Route::prefix('v1') -> group(function() :void  {
//     Route::get('tick-risk', [TickController::class,'tickRisk']);
// });

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::get('/tick-risk/{lat}/{lon}/{startDatetime?}/{endDatetime?}', function ($lat, $lon, $startDatetime=null, $endDatetime=null) {
    $startDatetime = request('startDatetime', now()->toIso8601String());
    $endDatetime = request('endDatetime', now()->toIso8601String());
    $risk = App\Services\TickService::getTickRisk($lat, $lon, $startDatetime, $endDatetime);
    return response()->json(['risk' => $risk]);
});
