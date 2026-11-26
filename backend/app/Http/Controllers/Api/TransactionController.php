<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\IdempotencyKeyConflictException;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class TransactionController extends Controller
{
    /**
     * Get authenticated user's transactions.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'type' => ['sometimes', 'in:income,expense,saving'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $transactions = $request->user()
            ->transactions()
            ->with([
                'category:id,name,type',
                'savingsGoal:id,name,status,target_amount',
            ])
            ->when(
                isset($filters['type']),
                fn ($query) => $query->where('type', $filters['type'])
            )
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);

        $transactions->through(
            fn (Transaction $transaction) => $this->transactionData($transaction)
        );

        return response()->json($transactions)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Get one transaction owned by the authenticated user.
     */
    public function show(Request $request, int $transaction): JsonResponse
    {
        $record = $request->user()
            ->transactions()
            ->with([
                'category:id,name,type',
                'savingsGoal:id,name,status,target_amount',
            ])
            ->whereKey($transaction)
            ->firstOrFail();

        return response()->json([
            'data' => $this->transactionData($record),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Create a transaction using an idempotency key.
     */
    public function store(Request $request, TransactionService $service): JsonResponse
    {
        $validatedHeader = Validator::make(
            ['idempotency_key' => $request->header('Idempotency-Key')],
            [
                'idempotency_key' => [
                    'required',
                    'string',
                    'max:128',
                    'regex:/\A[\x21-\x7E]+\z/',
                ],
            ],
            [
                'idempotency_key.required' => 'The Idempotency-Key header is required.',
                'idempotency_key.regex' => 'The Idempotency-Key header must contain visible ASCII characters without spaces.',
            ]
        )->validate();

        try {
            $result = $service->createIdempotent(
                $request->user(),
                $this->transactionPayload($request),
                $validatedHeader['idempotency_key']
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409)->header('Cache-Control', 'no-store, private');
        }

        return response()->json($result['body'], $result['status'])
            ->header('Cache-Control', 'no-store, private')
            ->header('Idempotency-Replayed', $result['replayed'] ? 'true' : 'false');
    }

    /**
     * Update an owned transaction.
     */
    public function update(
        Request $request,
        int $transaction,
        TransactionService $service
    ): JsonResponse {
        $record = $service->update(
            $request->user(),
            $transaction,
            $this->transactionPayload($request)
        );

        $record->load([
            'category:id,name,type',
            'savingsGoal:id,name,status,target_amount',
        ]);

        return response()->json([
            'data' => $this->transactionData($record),
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Delete an owned transaction.
     */
    public function destroy(
        Request $request,
        int $transaction,
        TransactionService $service
    ): JsonResponse {
        $service->delete($request->user(), $transaction);

        return response()->json(null, 204)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Keep the accepted transaction fields explicit.
     */
    private function transactionPayload(Request $request): array
    {
        return $request->only([
            'type',
            'category_id',
            'savings_goal_id',
            'saving_action',
            'amount',
            'transaction_date',
            'description',
            'notes',
        ]);
    }

    /**
     * Return a consistent and controlled transaction representation.
     */
    private function transactionData(Transaction $transaction): array
    {
        return [
            'id' => (int) $transaction->id,
            'type' => $transaction->type,
            'category_id' => $transaction->category_id,
            'savings_goal_id' => $transaction->savings_goal_id,
            'saving_action' => $transaction->saving_action,
            'amount' => (string) $transaction->amount,
            'transaction_date' => $transaction->transaction_date->toDateString(),
            'description' => $transaction->description,
            'notes' => $transaction->notes,
            'category' => $transaction->category ? [
                'id' => (int) $transaction->category->id,
                'name' => $transaction->category->name,
                'type' => $transaction->category->type,
            ] : null,
            'savings_goal' => $transaction->savingsGoal ? [
                'id' => (int) $transaction->savingsGoal->id,
                'name' => $transaction->savingsGoal->name,
                'status' => $transaction->savingsGoal->status,
                'target_amount' => (string) $transaction->savingsGoal->target_amount,
            ] : null,
            'created_at' => $transaction->created_at?->toISOString(),
            'updated_at' => $transaction->updated_at?->toISOString(),
        ];
    }
}
