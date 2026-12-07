<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReportRequest;
use App\Http\Resources\ReportResource;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function summary(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->summary($request->user(), $request->validated())
        );
    }

    public function trends(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->trends($request->user(), $request->validated())
        );
    }

    public function expenseCategories(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->expenseCategories(
                $request->user(),
                $request->validated()
            )
        );
    }

    public function monthly(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->monthly($request->user(), $request->validated())
        );
    }

    public function categories(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->categories($request->user(), $request->validated())
        );
    }

    public function yearly(
        ReportRequest $request,
        ReportService $service
    ): JsonResponse {
        return $this->respond(
            $service->yearly($request->user(), $request->validated())
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function respond(array $payload): JsonResponse
    {
        return (new ReportResource($payload))
            ->response()
            ->header('Cache-Control', 'no-store, private');
    }
}
