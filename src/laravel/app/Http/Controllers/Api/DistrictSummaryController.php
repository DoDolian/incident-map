<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Services\DistrictSummaryService;

class DistrictSummaryController extends Controller
{
    public function show(District $district)
    {
        return response()->json(DistrictSummaryService::build($district));
    }
}
