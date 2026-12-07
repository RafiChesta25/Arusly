<?php

namespace App\Services;

use App\Models\SavingsGoal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavingsGoalService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Return every goal owned by the user, with its current transaction balance.
     * Saving transactions are aggregated in one query to avoid N+1 queries.
     *
     * @return array<int, array<string, mixed>>
     */
    public function index(User $user): array
    {
        return $this->goalQuery($user)
            ->orderByRaw("CASE savings_goals.status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 ELSE 2 END")
            ->orderByRaw('savings_goals.deadline IS NULL')
            ->orderBy('savings_goals.deadline')
            ->orderBy('savings_goals.id')
            ->get()
            ->map(fn (SavingsGoal $goal) => $this->present($goal))
            ->all();
    }

    /**
     * Create a new active savings goal for the authenticated user.
     * A client cannot choose the owner or initial status.
     *
     * @return array<string, mixed>
     */
    public function create(User $user, array $input): array
    {
        $data = $this->validateCreate($input);

        return DB::transaction(function () use ($user, $data): array {
            $this->lockUser($user);

            $goal = $user->savingsGoals()->create([
                'name' => $data['name'],
                'icon' => $data['icon'] ?? null,
                'target_amount' => $data['target_amount'],
                'start_date' => $data['start_date'] ?? null,
                'duration_months' => $data['duration_months'] ?? null,
                'deadline' => $data['deadline'] ?? null,
                'description' => $data['description'] ?? null,
                'status' => 'active',
            ]);

            $freshGoal = $this->goalQuery($user)
                ->where('savings_goals.id', $goal->id)
                ->firstOrFail();

            return $this->present($freshGoal);
        }, 3);
    }

    /**
     * Update goal metadata and/or status, scoped to the authenticated user.
     * Archived goals are terminal and cannot be reactivated.
     *
     * @return array<string, mixed>
     */
    public function update(User $user, int $goalId, array $input): array
    {
        $data = $this->validateUpdate($input);

        return DB::transaction(function () use ($user, $goalId, $data): array {
            // Keep the same lock order used by TransactionService:
            // user row first, then savings goal row.
            $this->lockUser($user);

            $goal = $user->savingsGoals()
                ->whereKey($goalId)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $goal->status === 'archived'
                && isset($data['status'])
                && $data['status'] !== 'archived'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Target tabungan yang sudah diarsipkan tidak dapat diaktifkan kembali.',
                ]);
            }

            // Lowering the target can complete a goal without a new deposit.
            $percentageBefore = array_key_exists('target_amount', $data)
                ? (float) ($this->goalProgress($user, $goalId)['progress_percentage'] ?? 0)
                : null;

            $goal->update($data);

            $freshGoal = $this->goalQuery($user)
                ->where('savings_goals.id', $goal->id)
                ->firstOrFail();

            if ($percentageBefore !== null) {
                // Resolved from the container: NotificationService already
                // depends on this service, so constructor injection would cycle.
                app(NotificationService::class)->notifyGoalAchieved(
                    $user,
                    $goalId,
                    $percentageBefore
                );
            }

            return $this->present($freshGoal);
        }, 3);
    }

    /**
     * Delete a goal only when it has no linked savings transactions.
     * The user mutex serializes this check with TransactionService writes.
     */
    public function delete(User $user, int $goalId): void
    {
        DB::transaction(function () use ($user, $goalId): void {
            $this->lockUser($user);

            $goal = $user->savingsGoals()
                ->whereKey($goalId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($goal->transactions()->exists()) {
                throw ValidationException::withMessages([
                    'savings_goal' => 'Target tabungan yang sudah memiliki transaksi tidak dapat dihapus.',
                ]);
            }

            $goal->delete();
        }, 3);
    }

    /** @return array<string, mixed> */
    private function validateCreate(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:100'],
            'icon' => ['sometimes', 'nullable', 'string', Rule::in(SavingsGoal::ICONS)],
            'target_amount' => ['required', 'integer', 'min:1'],
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'duration_months' => ['sometimes', 'required', 'integer', 'in:1,3,6,12,24'],
            'deadline' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ])->validate();

        return $this->resolveSchedule($data, true);
    }

    /** @return array<string, mixed> */
    private function validateUpdate(array $input): array
    {
        if (isset($input['name']) && is_string($input['name'])) {
            $input['name'] = trim($input['name']);
        }

        $data = Validator::make($input, [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'icon' => ['sometimes', 'nullable', 'string', Rule::in(SavingsGoal::ICONS)],
            'target_amount' => ['sometimes', 'required', 'integer', 'min:1'],
            'start_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'duration_months' => ['sometimes', 'required', 'integer', 'in:1,3,6,12,24'],
            'deadline' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'required', 'in:active,paused,archived'],
        ])->validate();

        if ($data === []) {
            throw ValidationException::withMessages([
                'savings_goal' => 'Pilih setidaknya satu informasi target tabungan untuk diubah.',
            ]);
        }

        return $this->resolveSchedule($data);
    }

    /**
     * Resolve the target schedule.
     *
     * When a start date and duration are provided, the deadline
     * is calculated by the backend.
     *
     * Legacy requests using deadline remain supported.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolveSchedule(
        array $data,
        bool $creating = false
    ): array {
        $hasStartDate = array_key_exists('start_date', $data);
        $hasDuration = array_key_exists('duration_months', $data);

        if ($hasStartDate !== $hasDuration) {
            throw ValidationException::withMessages([
                $hasStartDate ? 'duration_months' : 'start_date' => 'Tanggal mulai dan durasi harus diisi bersamaan.',
            ]);
        }

        if ($hasStartDate && $hasDuration) {
            $duration = (int) $data['duration_months'];

            $data['duration_months'] = $duration;
            $data['deadline'] = $this->calculateDeadline(
                $data['start_date'],
                $duration
            );
        } elseif ($creating) {
            $data['start_date'] = null;
            $data['duration_months'] = null;
            $data['deadline'] = $data['deadline'] ?? null;
        }

        return $data;
    }

    /**
     * Calculate deadline without overflowing the destination month.
     */
    private function calculateDeadline(
        string $startDate,
        int $durationMonths
    ): string {
        return CarbonImmutable::parse($startDate, self::TZ)
            ->addMonthsNoOverflow($durationMonths)
            ->toDateString();
    }

    /**
     * Shared, owner-scoped query for a goal and its aggregated saving balance.
     */
    private function goalQuery(User $user): HasMany
    {
        $today = CarbonImmutable::now(self::TZ)->toDateString();

        $totals = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'saving')
            // Whole-day bound: SQLite keeps the date cast's 00:00:00 suffix.
            ->where('transaction_date', '<=', $today.' 23:59:59')
            ->groupBy('savings_goal_id')
            ->select('savings_goal_id')
            ->selectRaw(<<<'SQL'
                COALESCE(
                    SUM(
                        CASE
                            WHEN saving_action = 'deposit'
                            THEN CAST(amount AS DECIMAL(20, 0))
                            ELSE -CAST(amount AS DECIMAL(20, 0))
                        END
                    ),
                    0
                ) AS accumulated_amount,
                COUNT(*) AS transaction_count
                SQL);

        return $user->savingsGoals()
            ->leftJoinSub($totals, 'goal_totals', function ($join) {
                $join->on(
                    'goal_totals.savings_goal_id',
                    '=',
                    'savings_goals.id'
                );
            })
            ->select('savings_goals.*')
            ->selectRaw('COALESCE(goal_totals.accumulated_amount, 0) AS accumulated_amount')
            ->selectRaw('COALESCE(goal_totals.transaction_count, 0) AS transaction_count');
    }

    /**
     * Current progress for one owned goal, using the same aggregate as the
     * management page.
     *
     * @return array<string, mixed>|null
     */
    public function goalProgress(User $user, int $goalId): ?array
    {
        $goal = $this->goalQuery($user)
            ->where('savings_goals.id', $goalId)
            ->first();

        return $goal ? $this->present($goal) : null;
    }

    /**
     * Active goals that have a deadline, with their current progress.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeGoalProgress(User $user): array
    {
        return $this->goalQuery($user)
            ->where('savings_goals.status', 'active')
            ->whereNotNull('savings_goals.deadline')
            ->orderBy('savings_goals.deadline')
            ->orderBy('savings_goals.id')
            ->get()
            ->map(fn (SavingsGoal $goal) => $this->present($goal))
            ->all();
    }

    /** @return array<string, mixed> */
    private function present(SavingsGoal $goal): array
    {
        $targetAmount = (int) $goal->target_amount;
        $accumulatedAmount = (int) ($goal->getAttribute('accumulated_amount') ?? 0);

        $progressPercentage = min(
            round($accumulatedAmount / $targetAmount * 100, 2),
            100
        );

        return [
            'id' => (int) $goal->id,
            'name' => $goal->name,
            'icon' => $goal->icon,
            'target_amount' => (string) $targetAmount,
            'accumulated_amount' => (string) $accumulatedAmount,
            'remaining_amount' => (string) max($targetAmount - $accumulatedAmount, 0),
            'progress_percentage' => $progressPercentage,
            'transaction_count' => (int) ($goal->getAttribute('transaction_count') ?? 0),
            'start_date' => $goal->start_date?->toDateString(),
            'duration_months' => $goal->duration_months !== null
                ? (int) $goal->duration_months
                : null,
            'deadline' => $goal->deadline?->toDateString(),
            'description' => $goal->description,
            'status' => $goal->status,
        ];
    }

    private function lockUser(User $user): void
    {
        // Same per-user mutex and lock order as TransactionService.
        User::query()
            ->whereKey($user->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
