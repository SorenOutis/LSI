<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\YearWrapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class YearWrapController extends Controller
{
    public function __invoke(Request $request, int $year, YearWrapService $service): JsonResponse
    {
        abort_unless($year === YearWrapService::DEFAULT_YEAR, 404);

        return response()->json($service->forUser($request->user(), $year));
    }
}
