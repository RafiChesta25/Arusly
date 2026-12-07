<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\AruslyNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    private const TZ = 'Asia/Jakarta';

    public function __construct(
        private readonly BudgetUsageService $budgetUsage,
        private readonly SavingsGoalService $savingsGoals
    ) {}

    /**
     * Evaluate budgets touched by expense transaction dates and create the
     * threshold notifications that have not been sent for that period yet.
     *
     * @param  array<int, string|null>  $dates
     */
    public function syncBudgetThresholds(User $user, array $dates): int
    {
        $dates = array_values(array_unique(array_filter(
            $dates,
            fn ($date) => is_string($date) && $date !== ''
        )));

        if ($dates === []) {
            return 0;
        }

        return DB::transaction(function () use ($user, $dates): int {
            $this->lockUser($user);

            $budgets = $user->budgets()
                ->with('category:id,name')
                ->where(function ($query) use ($dates) {
                    foreach ($dates as $date) {
                        // Compare against the whole day: SQLite stores the
                        // date casts with a 00:00:00 time suffix.
                        $query->orWhere(function ($query) use ($date) {
                            $query->where('period_start', '<=', "{$date} 23:59:59")
                                ->where('period_end', '>=', "{$date} 00:00:00");
                        });
                    }
                })
                ->get();

            if ($budgets->isEmpty()) {
                return 0;
            }

            $usageByBudgetId = $this->budgetUsage->forBudgets(
                $budgets,
                (int) $user->id
            );

            $created = 0;

            foreach ($budgets as $budget) {
                $usage = $usageByBudgetId[$budget->id] ?? null;

                if ($usage === null) {
                    continue;
                }

                $percentage = (float) $usage['usage_percentage'];
                $period = $budget->period_start->toDateString()
                    .':'.$budget->period_end->toDateString();
                $label = $budget->scope === 'category'
                    ? ($budget->category?->name ?? $budget->name)
                    : $budget->name;

                if ($percentage >= 80 && $percentage <= 100) {
                    $created += $this->sendOnce($user, [
                        'title' => 'Anggaran hampir habis',
                        'message' => "Anggaran {$label} sudah terpakai "
                            .round($percentage).'%. Perhatikan sisa anggaranmu.',
                        'type' => 'budget_warning',
                        'route' => 'budgets',
                        'reference_type' => 'budget',
                        'reference_id' => (int) $budget->id,
                    ], "budget:{$budget->id}:{$period}:80") ? 1 : 0;
                }

                if ($percentage > 100) {
                    $over = max(
                        (int) $usage['spent_amount'] - (int) $budget->amount_limit,
                        0
                    );

                    $created += $this->sendOnce($user, [
                        'title' => 'Anggaran terlampaui',
                        'message' => ($budget->scope === 'category'
                            ? "Pengeluaran kategori {$label}"
                            : "Pengeluaran anggaran {$label}")
                            .' sudah melebihi anggaran sebesar Rp'
                            .number_format($over, 0, ',', '.').'.',
                        'type' => 'budget_exceeded',
                        'route' => 'budgets',
                        'reference_type' => 'budget',
                        'reference_id' => (int) $budget->id,
                    ], "budget:{$budget->id}:{$period}:exceeded") ? 1 : 0;
                }
            }

            return $created;
        }, 3);
    }

    /**
     * Send the achievement notification only on a transition from below 100%
     * to at least 100%. The target amount is part of the dedupe key so a
     * raised target can produce a new achievement notification.
     */
    public function notifyGoalAchieved(
        User $user,
        int $goalId,
        ?float $percentageBefore
    ): bool {
        if ($percentageBefore === null || $percentageBefore >= 100) {
            return false;
        }

        return DB::transaction(function () use ($user, $goalId): bool {
            $this->lockUser($user);

            $goal = $this->savingsGoals->goalProgress($user, $goalId);

            if ($goal === null || (float) $goal['progress_percentage'] < 100) {
                return false;
            }

            return $this->sendOnce($user, [
                'title' => 'Target tabungan tercapai',
                'message' => "Selamat! Target {$goal['name']} berhasil tercapai.",
                'type' => 'savings_achieved',
                'route' => 'savings-goals',
                'reference_type' => 'savings_goal',
                'reference_id' => (int) $goal['id'],
            ], "savings_goal:{$goalId}:{$goal['target_amount']}:achieved");
        }, 3);
    }

    /**
     * Create deadline and overdue reminders for active, unfinished goals.
     * Running this repeatedly is safe because each goal/deadline pair has one
     * dedupe key per reminder kind.
     */
    public function syncSavingsDeadlines(User $user): int
    {
        return DB::transaction(function () use ($user): int {
            $this->lockUser($user);

            $today = CarbonImmutable::now(self::TZ)->startOfDay();
            $created = 0;

            foreach ($this->savingsGoals->activeGoalProgress($user) as $goal) {
                if (
                    $goal['deadline'] === null
                    || (float) $goal['progress_percentage'] >= 100
                ) {
                    continue;
                }

                $deadline = CarbonImmutable::parse(
                    $goal['deadline'],
                    self::TZ
                )->startOfDay();

                $key = "savings_goal:{$goal['id']}:{$goal['deadline']}";

                if ($deadline->lessThan($today)) {
                    $created += $this->sendOnce($user, [
                        'title' => 'Target tabungan terlambat',
                        'message' => "Target {$goal['name']} sudah melewati tenggat "
                            .'dan masih belum tercapai.',
                        'type' => 'savings_overdue',
                        'route' => 'savings-goals',
                        'reference_type' => 'savings_goal',
                        'reference_id' => (int) $goal['id'],
                    ], "{$key}:overdue") ? 1 : 0;

                    continue;
                }

                if ($deadline->greaterThan($today->addDays(7))) {
                    continue;
                }

                $days = (int) $today->diffInDays($deadline);
                $remaining = $days === 0 ? 'hari ini' : "{$days} hari";

                $created += $this->sendOnce($user, [
                    'title' => 'Target tabungan mendekati tenggat',
                    'message' => "Target {$goal['name']} akan jatuh tempo dalam "
                        ."{$remaining}. Yuk, lanjutkan menabung.",
                    'type' => 'savings_deadline',
                    'route' => 'savings-goals',
                    'reference_type' => 'savings_goal',
                    'reference_id' => (int) $goal['id'],
                ], "{$key}:deadline") ? 1 : 0;
            }

            return $created;
        }, 3);
    }

    /** @param array<string, mixed> $payload */
    private function sendOnce(User $user, array $payload, string $dedupeKey): bool
    {
        return DB::transaction(function () use ($user, $payload, $dedupeKey): bool {
            // Lock user row to serialize concurrent attempts for the same user.
            User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Check inside transaction using JSON field.
            $exists = $user->notifications()
                ->where('data->dedupe_key', $dedupeKey)
                ->exists();

            if ($exists) {
                return false;
            }

            $user->notify(new AruslyNotification([
                ...$payload,
                'dedupe_key' => $dedupeKey,
            ]));

            return true;
        }, 3);
    }

    private function lockUser(User $user): void
    {
        User::query()
            ->whereKey($user->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
