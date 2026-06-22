<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTickRequest;
use App\Http\Requests\UpdateTickRequest;
use App\Models\Tick;
use App\Services\TickRiskForecastService;
use App\Services\TickService;
use Illuminate\Http\Request;

class TickController extends Controller
{
    public function index()
    {
        //
    }

    public function tickRisk(): float
    {
        return TickService::getTickRisk(
            latitude: 56.238197,
            longitude: 38.727248,
            startDatetime: '2026-04-04T14:34:56',
            endDatetime: '2026-04-04T17:34:56'
        );
    }

    public function create()
    {
        //
    }

    public function store(StoreTickRequest $request)
    {
        //
    }

    public function show(Tick $tick)
    {
        //
    }

    public function edit(Tick $tick)
    {
        //
    }

    public function update(UpdateTickRequest $request, Tick $tick)
    {
        //
    }

    public function destroy(Tick $tick)
    {
        //
    }

    public function getForecast($lat, $lon, Request $request)
    {
        try {
            if (! is_numeric($lat) || ! is_numeric($lon)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid coordinates',
                ], 400);
            }

            $days = $request->get('days', 7);
            $forecast = TickRiskForecastService::getForecast((float) $lat, (float) $lon, (int) $days);

            return response()->json([
                'success' => true,
                'data' => $forecast,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
}
