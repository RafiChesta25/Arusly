<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SavingsGoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavingsGoalController extends Controller
{
    public function __construct(
        private readonly SavingsGoalService $savingsGoalService
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->savingsGoalService->index($request->user()),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): JsonResponse
    {
        $goal = $this->savingsGoalService->create(
            $request->user(),
            $request->all()
        );

        return response()->json([
            'data' => $goal,
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    public function update(Request $request, int $savingsGoal): JsonResponse
    {
        $goal = $this->savingsGoalService->update(
            $request->user(),
            $savingsGoal,
            $request->all()
        );

        return response()->json([
            'data' => $goal,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, int $savingsGoal): JsonResponse
    {
        $this->savingsGoalService->delete(
            $request->user(),
            $savingsGoal
        );

        return response()->json([], 204)
            ->header('Cache-Control', 'no-store, private');
    }
}
