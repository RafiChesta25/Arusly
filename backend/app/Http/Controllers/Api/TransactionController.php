<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\IdempotencyKeyConflictException;
use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TransactionController extends Controller
{
    /**
     * Get authenticated user's transactions.
     */
    public function index(Request $request): JsonResponse
    {
        $user =$request->user();

        $filters =$request->validate([
            'type' => ['sometimes', 'in:income,expense,saving'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'category_id' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                Rule::exists('categories', 'id')->where('user_id', $user->id),
            ],
            'savings_goal_id' => [
                'sometimes',
                'nullable',
                'integer',
                'min:1',
                Rule::exists('savings_goals', 'id')->where('user_id', $user->id),
            ],
            'date_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'amount_min' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'amount_max' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ]);

        $dateFrom =$filters['date_from'] ?? null;
        $dateTo =$filters['date_to'] ?? null;
        $amountMin =$filters['amount_min'] ?? null;
        $amountMax =$filters['amount_max'] ?? null;
        $search = trim((string) ($filters['search'] ?? ''));

        if ($dateFrom !== null &&$dateTo !== null && $dateFrom >$dateTo) {
            throw ValidationException::withMessages([
                'date_to' => 'Tanggal akhir tidak boleh lebih awal dari tanggal mulai.',
            ]);
        }

        if ($amountMin !== null &&$amountMax !== null && $amountMin >$amountMax) {
            throw ValidationException::withMessages([
                'amount_max' => 'Nominal maksimum tidak boleh lebih kecil dari nominal minimum.',
            ]);
        }

        $baseQuery =$user->transactions()
            ->when(
                isset($filters['type']),
                fn ($query) => $query->where('type',$filters['type'])
            )
           ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';

                $query->where(function ($query) use ($like) {
                    $query->where('description', 'like', $like)
                        ->orWhere('notes', 'like', $like)
                        ->orWhereHas(
                            'category',
                            fn ($query) => $query->where('name', 'like', $like)
                        )
                        ->orWhereHas(
                            'savingsGoal',
                            fn ($query) => $query->where('name', 'like', $like)
                        );
                });
            })
            ->when(
                ! empty($filters['category_id']),
                fn ($query) => $query->where('category_id',$filters['category_id'])
            )
            ->when(
                ! empty($filters['savings_goal_id']),
                fn ($query) =>$query->whereHas(
                    'savingsGoal',
                    fn ($query) => $query->whereKey($filters['savings_goal_id'])
                )
            )
            ->when(
                $dateFrom !== null,
                fn ($query) => $query->whereDate('transaction_date', '>=',$dateFrom)
            )
            ->when(
                $dateTo !== null,
                fn ($query) => $query->whereDate('transaction_date', '<=',$dateTo)
            )
            ->when(
                $amountMin !== null,
                fn ($query) => $query->where('amount', '>=',$amountMin)
            )
            ->when(
                $amountMax !== null,
                fn ($query) => $query->where('amount', '<=',$amountMax)
            );

        $transactions = (clone$baseQuery)
            ->with([
                'category:id,name,type,icon',
                'savingsGoal:id,name,icon,status,target_amount',
            ])
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15);

        $transactions->through(
            fn (Transaction $transaction) => $this->transactionData($transaction)
        );

        $pageDates = collect($transactions->items())
            ->pluck('transaction_date')
            ->filter()
            ->unique()
            ->values();

        $dailySummaries = [];

        if ($pageDates->isNotEmpty()) {
            $summaryRows = (clone$baseQuery)
                ->whereIn('transaction_date', $pageDates->all())
                ->selectRaw('DATE(transaction_date) as tx_date')
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) as income_total")
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) as expense_total")
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'deposit' THEN amount ELSE 0 END), 0) as saving_deposit_total")
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'withdrawal' THEN amount ELSE 0 END), 0) as saving_withdrawal_total")
                ->groupBy('tx_date')
                ->get();

            foreach ($summaryRows as$row) {
                $income = (int) round((float)$row->income_total);
                $expense = (int) round((float)$row->expense_total);
                $deposit = (int) round((float)$row->saving_deposit_total);
                $withdrawal = (int) round((float)$row->saving_withdrawal_total);

                $dailySummaries[$row->tx_date] = [
                    'income' => $income,
                    'expense' => $expense,
                    'saving_deposit' => $deposit,
                    'saving_withdrawal' => $withdrawal,
                    'saving_net' => $deposit -$withdrawal,
                ];
            }
        }

        $payload =$transactions->toArray();
        $payload['daily_summaries'] =$dailySummaries;

        return response()->json($payload)
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Get one transaction owned by the authenticated user.
     */
    public function show(Request $request, int$transaction): JsonResponse
    {
        $record =$request->user()
            ->transactions()
            ->with([
                'category:id,name,type,icon',
                'savingsGoal:id,name,icon,status,target_amount',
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
    public function store(Request $request, TransactionService$service): JsonResponse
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
            $result =$service->createIdempotent(
                $request->user(),$this->transactionPayload($request),$validatedHeader['idempotency_key']
            );
        } catch (IdempotencyKeyConflictException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 409)->header('Cache-Control', 'no-store, private');
        }

        return response()->json($result['body'],$result['status'])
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
        $record =$service->update(
            $request->user(),$transaction,
            $this->transactionPayload($request)
        );

        $record->load([
            'category:id,name,type,icon',
            'savingsGoal:id,name,icon,status,target_amount',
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
        $service->delete($request->user(),$transaction);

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
                'icon' => $transaction->category->icon,
            ] : null,
            'savings_goal' => $transaction->savingsGoal ? [
                'id' => (int) $transaction->savingsGoal->id,
                'name' => $transaction->savingsGoal->name,
                'icon' => $transaction->savingsGoal->icon,
                'status' => $transaction->savingsGoal->status,
                'target_amount' => (string) $transaction->savingsGoal->target_amount,
            ] : null,
            'created_at' => $transaction->created_at?->toISOString(),
            'updated_at' => $transaction->updated_at?->toISOString(),
        ];
    }
}
