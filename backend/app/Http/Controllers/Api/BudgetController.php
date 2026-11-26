<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Services\BudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BudgetController extends Controller
{
    /**
     * Get authenticated user's budgets.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'scope' => ['sometimes', 'in:overall,category'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $budgets = $request->user()
            ->budgets()
            ->with('category:id,name,type,is_active')
            ->when(
                isset($filters['scope']),
                fn ($query) => $query->where('scope', $filters['scope'])
            )
            ->orderByDesc('period_start')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);

        $budgets->through(
            fn (Budget $budget) => $this->budgetData($budget)
        );

        return response()->json($budgets)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Get one budget owned by the authenticated user.
     */
    public function show(Request $request, int $budget): JsonResponse
    {
        $record = $request->user()
            ->budgets()
            ->with('category:id,name,type,is_active')
            ->whereKey($budget)
            ->firstOrFail();

        return response()->json([
            'data' => $this->budgetData($record),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Create a budget.
     */
    public function store(
        Request $request,
        BudgetService $service
    ): JsonResponse {
        $budget = $service->create(
            $request->user(),
            $this->budgetPayload($request)
        );

        $budget->load('category:id,name,type,is_active');

        return response()->json([
            'data' => $this->budgetData($budget),
        ], 201)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Update an owned budget.
     */
    public function update(
        Request $request,
        int $budget,
        BudgetService $service
    ): JsonResponse {
        $record = $request->user()
            ->budgets()
            ->whereKey($budget)
            ->firstOrFail();

        $updated = $service->update(
            $request->user(),
            $record,
            $this->budgetPayload($request)
        );

        $updated->load('category:id,name,type,is_active');

        return response()->json([
            'data' => $this->budgetData($updated),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Only accept fields supported by BudgetService.
     */
    private function budgetPayload(Request $request): array
    {
        return $request->only([
            'scope',
            'category_id',
            'name',
            'amount_limit',
            'period_start',
            'period_end',
        ]);
    }

    /**
     * Return a controlled budget representation.
     */
    private function budgetData(Budget $budget): array
    {
        return [
            'id' => (int) $budget->id,
            'scope' => $budget->scope,
            'category_id' => $budget->category_id,
            'name' => $budget->name,
            'amount_limit' => (int) $budget->amount_limit,
            'period_start' => $budget->period_start->toDateString(),
            'period_end' => $budget->period_end->toDateString(),
            'category' => $budget->category ? [
                'id' => (int) $budget->category->id,
                'name' => $budget->category->name,
                'type' => $budget->category->type,
                'is_active' => (bool) $budget->category->is_active,
            ] : null,
            'created_at' => $budget->created_at?->toISOString(),
            'updated_at' => $budget->updated_at?->toISOString(),
        ];
    }
}
