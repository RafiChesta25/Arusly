<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TransactionReferenceController extends Controller
{
    /**
     * Return active categories owned by the authenticated user.
     */
    public function categories(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['sometimes', 'required', 'in:income,expense'],
        ]);

        $categories = $request->user()
            ->categories()
            ->where('is_active', true)
            ->when(
                isset($filters['type']),
                fn ($query) => $query->where('type', $filters['type'])
            )
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'icon']);

        return response()->json([
            'data' => $categories->map(fn ($category) => [
                'id' => (int) $category->id,
                'name' => $category->name,
                'type' => $category->type,
                'icon' => $category->icon,
            ])->values(),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Return savings goals that can be used for the selected action.
     */
    public function savingsGoals(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'for_action' => ['required', 'in:deposit,withdrawal'],
        ]);

        $allowedStatuses = $filters['for_action'] === 'deposit'
            ? ['active']
            : ['active', 'paused'];

        $goals = $request->user()
            ->savingsGoals()
            ->whereIn('status', $allowedStatuses)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'target_amount',
                'deadline',
                'status',
            ]);

        return response()->json([
            'data' => $goals->map(fn ($goal) => [
                'id' => (int) $goal->id,
                'name' => $goal->name,
                'target_amount' => (string) $goal->target_amount,
                'deadline' => $goal->deadline?->toDateString(),
                'status' => $goal->status,
            ])->values(),
        ])->header('Cache-Control', 'no-store, private');
    }

public function storeCategory(Request $request): JsonResponse
{
    $name = $request->input('name');

    if (is_string($name)) {
        $request->merge([
            'name' => trim($name),
        ]);
    }

    $data = $request->validate([
        'type' => ['required', 'in:income,expense'],

        'name' => [
            'required',
            'string',
            'max:100',
            Rule::unique('categories', 'name')
                ->where('user_id', $request->user()->id)
                ->where('type', $request->input('type')),
        ],

        'icon' => [
            'required',
            Rule::in([
                'utensils',
                'heart',
                'book-open',
                'wallet',
                'coffee',
                'ellipsis',
            ]),
        ],
    ]);

    $category = $request->user()->categories()->create([
        'name' => $data['name'],
        'type' => $data['type'],
        'icon' => $data['icon'],
        'is_active' => true,
    ]);

    return response()->json([
        'data' => [
            'id' => (int) $category->id,
            'name' => $category->name,
            'type' => $category->type,
            'icon' => $category->icon,
        ],
    ], 201)->header('Cache-Control', 'no-store, private');
}
}
