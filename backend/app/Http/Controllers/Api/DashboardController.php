<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardRequest;
use App\Http\Resources\DashboardResource;
use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(DashboardRequest $request, DashboardService $service): JsonResponse
    {
        $payload = $service->build(
            $request->user(),
            $request->validated('chart_period') ?? '7d'
        );

        return (new DashboardResource($payload['data']))
            ->additional(['meta' => $payload['meta']])
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }
}
