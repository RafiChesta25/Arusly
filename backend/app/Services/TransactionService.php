<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyConflictException;
use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use stdClass;

class TransactionService
{
    // shortcut: per-transaction cap; PHP int overflow needs >9.2M max rows for one user, raise only with a wider aggregate type.
    private const MAX_AMOUNT = 1_000_000_000_000;

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SavingsGoalService $savingsGoals
    ) {}

    public function create(User $user, array $data): Transaction
    {
        $data = $this->validate($data);

        // 3 attempts lets Laravel retry a genuine deadlock; validation errors are not retried.
        return DB::transaction(function () use ($user, $data) {
            $this->lockUser($user);

            return $this->createWithinUserLock($user, $data);
        }, 3);
    }

    /**
     * Create a transaction exactly once for a user-scoped idempotency key.
     *
     * The user's row lock serializes finance writes for that user. The transaction,
     * idempotency record, and response snapshot commit atomically.
     *
     * @return array{status: int, body: array<string, mixed>, replayed: bool}
     */
    public function createIdempotent(User $user, array $data, string $idempotencyKey): array
    {
        $data = $this->validate($data);
        $requestHash = $this->requestHash($data);
        $keyHash = hash('sha256', $idempotencyKey);

        return DB::transaction(function () use ($user, $data, $requestHash, $keyHash) {
            // Reuse the same per-user mutex as normal TransactionService writes.
            $this->lockUser($user);

            $existing = IdempotencyKey::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals($existing->request_hash, $requestHash)) {
                    throw new IdempotencyKeyConflictException(
                        'This Idempotency-Key has already been used with a different request payload.'
                    );
                }

                return [
                    'status' => $existing->response_status,
                    'body' => $existing->response_body,
                    'replayed' => true,
                ];
            }

            $transaction = $this->createWithinUserLock($user, $data);
            $body = $this->transactionResponseBody($transaction);

            IdempotencyKey::query()->create([
                'user_id' => $user->id,
                'idempotency_key_hash' => $keyHash,
                'request_hash' => $requestHash,
                'response_status' => 201,
                'response_body' => $body,
            ]);

            return [
                'status' => 201,
                'body' => $body,
                'replayed' => false,
            ];
        }, 3);
    }

    /** Run existing transaction business rules after the user mutex has been acquired. */
    private function createWithinUserLock(User $user, array $data): Transaction
    {
        $goal = $this->lockGoal($user, $data);
        $goalBefore = $goal ? $this->goalPercentage($user, (int) $goal->id) : null;
        $this->assertCategory($user, $data);
        $this->assertBalance($user, null, $data, $goal);

        $transaction = $user->transactions()->create($this->attributes($data));

        if ($goal) {
            $this->notifications->notifyGoalAchieved(
                $user,
                (int) $goal->id,
                $goalBefore
            );
        }

        if ($data['type'] === 'expense') {
            $this->notifications->syncBudgetThresholds(
                $user,
                [$data['transaction_date']]
            );
        }

        return $transaction;
    }

    /** Build a stable hash from normalized, validated transaction fields only. */
    private function requestHash(array $data): string
    {
        $canonicalPayload = [
            'type' => (string) $data['type'],
            'category_id' => isset($data['category_id']) ? (int) $data['category_id'] : null,
            'savings_goal_id' => isset($data['savings_goal_id']) ? (int) $data['savings_goal_id'] : null,
            'saving_action' => $data['saving_action'] ?? null,
            'amount' => (int) $data['amount'],
            'transaction_date' => (string) $data['transaction_date'],
            'description' => (string) $data['description'],
            'notes' => $data['notes'] ?? null,
        ];

        return hash('sha256', json_encode(
            $canonicalPayload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        ));
    }

    /** Snapshot the original create response so later retries replay the same result. */
    private function transactionResponseBody(Transaction $transaction): array
    {
        return [
            'data' => [
                'id' => (int) $transaction->id,
                'type' => $transaction->type,
                'category_id' => $transaction->category_id === null ? null : (int) $transaction->category_id,
                'savings_goal_id' => $transaction->savings_goal_id === null ? null : (int) $transaction->savings_goal_id,
                'saving_action' => $transaction->saving_action,
                'amount' => (string) $transaction->amount,
                'transaction_date' => $transaction->transaction_date->toDateString(),
                'description' => $transaction->description,
                'notes' => $transaction->notes,
                'created_at' => $transaction->created_at?->toISOString(),
                'updated_at' => $transaction->updated_at?->toISOString(),
            ],
        ];
    }

    public function update(User $user, int $transactionId, array $data): Transaction
    {
        $data = $this->validate($data);

        return DB::transaction(function () use ($user, $transactionId, $data) {
            $this->lockUser($user);

            $transaction = $this->ownedTransaction($user, $transactionId);
            $oldType = $transaction->type;
            $oldDate = $transaction->transaction_date->toDateString();
            $oldGoalId = $transaction->savings_goal_id === null
                ? null
                : (int) $transaction->savings_goal_id;
            $newGoalId = $data['type'] === 'saving'
                ? (int) $data['savings_goal_id']
                : null;
            $oldGoalBefore = $oldGoalId
                ? $this->goalPercentage($user, $oldGoalId)
                : null;
            $newGoalBefore = $newGoalId !== null && $newGoalId !== $oldGoalId
                ? $this->goalPercentage($user, $newGoalId)
                : $oldGoalBefore;

            $goal = $this->lockGoal($user, $data, $transaction);
            $this->assertOldGoalIsNotArchived($user, $transaction, $data);
            $this->assertCategory($user, $data, $transaction);
            $this->assertBalance($user, $transaction->id, $data, $goal);
            $this->assertOldGoal($user, $transaction, $data);

            $transaction->update($this->attributes($data));

            if ($oldType === 'expense' || $data['type'] === 'expense') {
                $this->notifications->syncBudgetThresholds(
                    $user,
                    [$oldDate, $data['transaction_date']]
                );
            }

            if ($oldGoalId !== null && $oldGoalId !== $newGoalId) {
                $this->notifications->notifyGoalAchieved(
                    $user,
                    $oldGoalId,
                    $oldGoalBefore
                );
            }

            if ($newGoalId !== null) {
                $this->notifications->notifyGoalAchieved(
                    $user,
                    $newGoalId,
                    $newGoalBefore
                );
            }

            return $transaction;
        }, 3);
    }

    public function delete(User $user, int $transactionId): void
    {
        DB::transaction(function () use ($user, $transactionId) {
            $this->lockUser($user);

            $transaction = $this->ownedTransaction($user, $transactionId);
            $wasExpense = $transaction->type === 'expense';
            $transactionDate = $transaction->transaction_date->toDateString();

            if ($transaction->type === 'saving') {
                $goal = $user->savingsGoals()
                    ->whereKey($transaction->savings_goal_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $remaining = $this->goalBalanceExcluding($user, $goal->id, $transaction->id);

                if ($remaining < 0) {
                    throw ValidationException::withMessages([
                        'transaction' => 'Deleting this transaction would make the savings goal balance negative.',
                    ]);
                }
            }

            $transaction->delete();

            if ($wasExpense) {
                $this->notifications->syncBudgetThresholds(
                    $user,
                    [$transactionDate]
                );
            }
        }, 3);
    }

    /**
     * @return array{total_balance: int, total_savings: int, available_balance: int}
     */
    public function balances(User $user): array
    {
        $totals = $this->totals($user);
        $totalBalance = $totals->income - $totals->expense;
        $totalSavings = $totals->deposit - $totals->withdrawal;

        return [
            'total_balance' => $totalBalance,
            'total_savings' => $totalSavings,
            'available_balance' => $totalBalance - $totalSavings,
        ];
    }

    public function goalBalance(User $user, int $savingsGoalId): int
    {
        // Read-only ownership check: an unknown or foreign goal is a 404, not a zero balance.
        $user->savingsGoals()->whereKey($savingsGoalId)->firstOrFail();

        return $this->goalBalanceExcluding($user, $savingsGoalId, null);
    }

    private function goalPercentage(User $user, int $savingsGoalId): ?float
    {
        $goal = $this->savingsGoals->goalProgress($user, $savingsGoalId);

        return $goal === null ? null : (float) $goal['progress_percentage'];
    }

    private function validate(array $data): array
    {
        $data = Validator::make($data, [
            'type' => ['required', 'in:income,expense,saving'],

            // Income wajib memiliki kategori.
            // Expense boleh tanpa kategori.
            'category_id' => [
                'nullable',
                'required_if:type,income',
                'integer',
                'min:1',
            ],

            'savings_goal_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'saving_action' => [
                'nullable',
                'in:deposit,withdrawal',
            ],

            'amount' => [
                'required',
                'integer',
                'min:1',
                'max:'.self::MAX_AMOUNT,
            ],

            'transaction_date' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.now('Asia/Jakarta')->toDateString(),
            ],

            'description' => [
                'required',
                'string',
                'max:150',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ], [
            'category_id.required_if' => 'Transaksi income wajib memiliki kategori.',

            'transaction_date.before_or_equal' => 'Tanggal transaksi tidak boleh melebihi hari ini.',
        ])->validate();

        if ($data['type'] === 'saving') {
            if (
                empty($data['savings_goal_id'])
                || empty($data['saving_action'])
            ) {
                throw ValidationException::withMessages([
                    'savings_goal_id' => 'A savings transaction needs a goal and an action.',
                ]);
            }

            if (! empty($data['category_id'])) {
                throw ValidationException::withMessages([
                    'category_id' => 'A savings transaction must not have a category.',
                ]);
            }
        } else {
            if (
                ! empty($data['savings_goal_id'])
                || ! empty($data['saving_action'])
            ) {
                throw ValidationException::withMessages([
                    'savings_goal_id' => 'Income and expense transactions must not have a savings goal or action.',
                ]);
            }
        }

        return $data;
    }

    private function lockUser(User $user): void
    {
        // Same mutex as BudgetService: all finance writes for a user run one at a time.
        User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    private function ownedTransaction(User $user, int $transactionId): Transaction
    {
        // Scoped to the owner: another user's id is a 404, never a cross-user read.
        return $user->transactions()->whereKey($transactionId)->lockForUpdate()->firstOrFail();
    }

    private function lockGoal(User $user, array $data, ?Transaction $transaction = null): ?SavingsGoal
    {
        if ($data['type'] !== 'saving') {
            return null;
        }

        $goal = $user->savingsGoals()->whereKey($data['savings_goal_id'])->lockForUpdate()->first();

        if (! $goal) {
            throw ValidationException::withMessages([
                'savings_goal_id' => 'The savings goal must belong to you.',
            ]);
        }

        if ($goal->status === 'archived') {
            // Archived goals stay closed to new activity; only corrections to their own rows pass.
            if (! $this->isHistoricalCorrection($transaction, $data)) {
                throw ValidationException::withMessages([
                    'savings_goal_id' => 'An archived savings goal cannot receive transactions.',
                ]);
            }

            return $goal;
        }

        if ($data['saving_action'] === 'deposit' && $goal->status !== 'active') {
            throw ValidationException::withMessages([
                'savings_goal_id' => 'Deposits require an active savings goal.',
            ]);
        }

        return $goal;
    }

    private function isHistoricalCorrection(?Transaction $transaction, array $data): bool
    {
        return $transaction !== null
            && $transaction->type === 'saving'
            && (int) $transaction->savings_goal_id === (int) $data['savings_goal_id']
            && $transaction->saving_action === $data['saving_action'];
    }

    private function assertOldGoalIsNotArchived(User $user, Transaction $transaction, array $data): void
    {
        if ($transaction->type !== 'saving') {
            return;
        }

        $goalId = (int) $transaction->savings_goal_id;

        if ($data['type'] === 'saving' && (int) $data['savings_goal_id'] === $goalId) {
            return; // lockGoal already checked the same goal.
        }

        $goal = $user->savingsGoals()->whereKey($goalId)->lockForUpdate()->firstOrFail();

        if ($goal->status === 'archived') {
            throw ValidationException::withMessages([
                'savings_goal_id' => 'An archived savings goal only allows corrections to its existing transactions.',
            ]);
        }
    }

    private function assertCategory(User $user, array $data, ?Transaction $transaction = null): void
    {
        if ($data['type'] === 'saving' || empty($data['category_id'])) {
            return;
        }

        $category = Category::query()
            ->whereKey($data['category_id'])
            ->where('user_id', $user->id)
            ->where('type', $data['type'])
            ->lockForUpdate()
            ->first();

        // Historical rows keep their own category after deactivation.
        $keepsHistoricalCategory = $transaction
            && $transaction->type === $data['type']
            && (int) $transaction->category_id === (int) $data['category_id'];

        if (! $category || (! $category->is_active && ! $keepsHistoricalCategory)) {
            throw ValidationException::withMessages([
                'category_id' => "The category must be an active {$data['type']} category owned by you.",
            ]);
        }
    }

    private function assertBalance(User $user, ?int $excludeTransactionId, array $data, ?SavingsGoal $goal): void
    {
        if ($data['type'] !== 'saving') {
            return;
        }

        if ($data['saving_action'] === 'deposit') {
            $totals = $this->totals($user, $excludeTransactionId);
            $available = ($totals->income - $totals->expense)
                - ($totals->deposit + $data['amount'] - $totals->withdrawal);

            if ($available < 0) {
                throw ValidationException::withMessages([
                    'amount' => 'The deposit exceeds your available balance.',
                ]);
            }

            return;
        }

        $remaining = $this->goalBalanceExcluding($user, $goal->id, $excludeTransactionId) - $data['amount'];

        if ($remaining < 0) {
            throw ValidationException::withMessages([
                'amount' => 'The withdrawal exceeds the savings goal balance.',
            ]);
        }
    }

    private function assertOldGoal(User $user, Transaction $transaction, array $data): void
    {
        // Removing a deposit from its goal can under-fund earlier withdrawals, even when the new transaction targets another goal.
        if ($transaction->type !== 'saving' || $transaction->saving_action !== 'deposit') {
            return;
        }

        $goalId = (int) $transaction->savings_goal_id;
        $user->savingsGoals()->whereKey($goalId)->lockForUpdate()->firstOrFail();

        $remaining = $this->goalBalanceExcluding($user, $goalId, $transaction->id);

        if ($data['type'] === 'saving' && (int) $data['savings_goal_id'] === $goalId) {
            $remaining += $data['saving_action'] === 'deposit' ? $data['amount'] : -$data['amount'];
        }

        if ($remaining < 0) {
            throw ValidationException::withMessages([
                'savings_goal_id' => 'This change would make the savings goal balance negative.',
            ]);
        }
    }

    private function attributes(array $data): array
    {
        $isSaving = $data['type'] === 'saving';

        return [
            'category_id' => $isSaving ? null : ($data['category_id'] ?? null),
            'savings_goal_id' => $isSaving ? $data['savings_goal_id'] : null,
            'type' => $data['type'],
            'saving_action' => $isSaving ? $data['saving_action'] : null,
            'amount' => $data['amount'],
            'transaction_date' => $data['transaction_date'],
            'description' => $data['description'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function totals(User $user, ?int $excludeTransactionId = null): stdClass
    {
        return DB::table('transactions')
            ->where('user_id', $user->id)
            ->when($excludeTransactionId, fn ($query) => $query->where('id', '!=', $excludeTransactionId))
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense,
                COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'deposit' THEN amount ELSE 0 END), 0) AS deposit,
                COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'withdrawal' THEN amount ELSE 0 END), 0) AS withdrawal
                SQL)
            ->first();
    }

    private function goalBalanceExcluding(User $user, int $savingsGoalId, ?int $excludeTransactionId): int
    {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('savings_goal_id', $savingsGoalId)
            ->when($excludeTransactionId, fn ($query) => $query->where('id', '!=', $excludeTransactionId))
            ->selectRaw("COALESCE(SUM(CASE WHEN saving_action = 'deposit' THEN CAST(amount AS DECIMAL(20, 0)) ELSE -CAST(amount AS DECIMAL(20, 0)) END), 0) AS balance")
            ->first();

        return (int) $row->balance;
    }
}
