<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalysisRequest;
use App\Http\Resources\AnalysisResource;
use App\Services\AnalysisService;
use App\Services\AnalysisTrendService;
use App\Services\AnalysisCategoryService;
use Illuminate\Http\JsonResponse;

class AnalysisController extends Controller
{
    public function summary(
        AnalysisRequest $request,
        AnalysisService $service
    ): JsonResponse {
        $payload = $service->summary(
            $request->user(),
            $request->validated()
        );

        return (new AnalysisResource($payload))
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }

    public function trends(
        AnalysisRequest $request,
        AnalysisTrendService $service
    ): JsonResponse {
        $payload = $service->trends(
            $request->user(),
            $request->validated()
        );

        return (new AnalysisResource($payload))
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }
    public function categories(
    AnalysisRequest $request,
    AnalysisCategoryService $service
): JsonResponse {
    $payload = $service->categories(
        $request->user(),
        $request->validated()
    );

    return (new AnalysisResource($payload))
        ->response()
        ->header('Cache-Control', 'no-store, private');
}
}
