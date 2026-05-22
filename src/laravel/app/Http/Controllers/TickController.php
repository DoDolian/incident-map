<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTickRequest;
use App\Http\Requests\UpdateTickRequest;
use App\Models\Tick;
use App\Services\TickService;

class TickController extends Controller
{
    /**
     * Display a listing of the resource.
    */
    public function index()
    {
        }

        public function tickRisk(): float
        {
            return TickService::getTickRisk(latitude: 56.238197, longitude: 38.727248, datetime: '2026-04-04T14:34:56');
            }
            /**
         * Show the form for creating a new resource.
        */
        public function create()
        {
            //
            }

            /**
             * Store a newly created resource in storage.
            */
            public function store(StoreTickRequest $request)
            {
                //
                }

                /**
                 * Display the specified resource.
     */
    public function show(Tick $tick)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tick $tick)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTickRequest $request, Tick $tick)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tick $tick)
    {
        //
    }
}
