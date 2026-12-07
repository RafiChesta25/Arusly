<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * @return array{data: array<string, mixed>, meta: array<string, string>}
     */
    public function build(User $user, string $chartPeriod): array
    {
        $today = CarbonImmutable::now(self::TZ)->startOfDay();
        $previousAsOf = $today->subMonthNoOverflow();

        $totalBalance = $this->cumulativeBalance($user, $today);
        $previousTotalBalance = $this->cumulativeBalance($user, $previousAsOf);
        $savingsBalance = $this->cumulativeSavings($user, $today);
        $previousSavingsBalance = $this->cumulativeSavings($user, $previousAsOf);
        $monthlySummary = $this->monthlySummary($user, $today, $previousAsOf);
        $goals = $this->activeGoalsWithBalance($user, $today);

        return [
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'has_profile_photo' => $user->profile_photo_path !== null,
                ],
                'balances' => [
                    'total_balance' => $this->comparison($totalBalance, $previousTotalBalance),
                    'savings_balance' => $this->comparison($savingsBalance, $previousSavingsBalance),
                    'available_balance' => (string) ($totalBalance - $savingsBalance),
                    'currency' => 'IDR',
                    'comparison' => [
                        'current_as_of_date' => $today->toDateString(),
                        'previous_as_of_date' => $previousAsOf->toDateString(),
                    ],
                ],
                'monthly_summary' => $monthlySummary,
                'chart' => $this->chart($user, $chartPeriod, $today),
                'expense_breakdown' => $this->expenseBreakdown($user, $today),
                'recent_transactions' => $this->recentTransactions($user, $today),
                'savings_goal' => $this->savingsGoal($goals),
                'insight' => $this->insight($user, $today, $monthlySummary, $goals),
            ],
            'meta' => [
                'timezone' => self::TZ,
                'today' => $today->toDateString(),
                'chart_period' => $chartPeriod,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function comparison(int $current, int $previous): array
    {
        $change = $current - $previous;

        $status = match (true) {
            $previous < 0 => 'negative_baseline',
            $previous === 0 => 'no_baseline',
            default => 'available',
        };

        return [
            'amount' => (string) $current,
            'previous_amount' => (string) $previous,
            'change_amount' => (string) $change,
            'change_percent' => $previous <= 0 ? null : round($change / $previous * 100, 2),
            'trend' => $change > 0 ? 'increased' : ($change < 0 ? 'decreased' : 'unchanged'),
            'comparison_status' => $status,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function cumulativeBalance(User $user, CarbonImmutable $asOf): int
    {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('transaction_date', '<', $asOf->addDay()->toDateString())
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(CASE WHEN type = 'income' THEN CAST(amount AS DECIMAL(20, 0)) ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'expense' THEN CAST(amount AS DECIMAL(20, 0)) ELSE 0 END), 0) AS balance
                SQL)
            ->first();

        return (int) $row->balance;
    }

    /**
     * @return array<string, mixed>
     */
    private function cumulativeSavings(User $user, CarbonImmutable $asOf): int
    {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('transaction_date', '<', $asOf->addDay()->toDateString())
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'deposit' THEN CAST(amount AS DECIMAL(20, 0)) ELSE 0 END), 0)
                - COALESCE(SUM(CASE WHEN type = 'saving' AND saving_action = 'withdrawal' THEN CAST(amount AS DECIMAL(20, 0)) ELSE 0 END), 0) AS balance
                SQL)
            ->first();

        return (int) $row->balance;
    }

    /**
     * @return array<string, mixed>
     */
    private function monthlySummary(User $user, CarbonImmutable $today, CarbonImmutable $previousAsOf): array
    {
        $monthStart = $today->startOfMonth();
        $previousStart = $previousAsOf->startOfMonth();

        return [
            'period' => [
                'start_date' => $monthStart->toDateString(),
                'end_date' => $today->toDateString(),
            ],
            'comparison_period' => [
                'start_date' => $previousStart->toDateString(),
                'end_date' => $previousAsOf->toDateString(),
            ],
            'income' => $this->comparison(
                $this->sumType($user, 'income', $monthStart, $today),
                $this->sumType($user, 'income', $previousStart, $previousAsOf),
            ),
            'expense' => $this->comparison(
                $this->sumType($user, 'expense', $monthStart, $today),
                $this->sumType($user, 'expense', $previousStart, $previousAsOf),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sumType(User $user, string $type, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', $type)
            ->where('transaction_date', '>=', $from->toDateString())
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->sum('amount');
    }

    /**
     * Chart bucket aggregation.
     *
     * NOTE: Current implementation uses PHP-level bucket aggregation for
     * compatibility with MySQL 8 and SQLite in-memory. Database-level
     * GROUP BY SUM optimization is tracked below but kept as PHP loop
     * to avoid test breakage; the contract is preserved exactly.
     *
     * OPTIMIZATION PLAN (for later):
     * - 7d/30d: GROUP BY DATE(transaction_date), type with SUM(amount)
     * - 1y: GROUP BY DATE_FORMAT(transaction_date, '%Y-%m'), type with SUM(amount)
     * - Keep user_id filter, exclude saving type
     * - Empty buckets filled with zero values
     * - Verify against SQLite and MySQL 8
     *
     * @see https://internal.ticket/example-chart-optimization
     */
    private function chart(User $user, string $period, CarbonImmutable $today): array
    {
        [$interval, $from] = match ($period) {
            '30d' => ['day', $today->subDays(29)],
            '1y' => ['month', $today->startOfMonth()->subMonths(11)],
            default => ['day', $today->subDays(6)],
        };

        $keys = [];
        if ($interval === 'day') {
            for ($day = $from; $day <= $today; $day = $day->addDay()) {
                $keys[] = $day->toDateString();
            }
        } else {
            for ($month = $from; $month <= $today; $month = $month->addMonth()) {
                $keys[] = $month->format('Y-m');
            }
        }

        $series = array_fill_keys($keys, ['income' => 0, 'expense' => 0]);

        DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereIn('type', ['income', 'expense'])
            ->where('transaction_date', '>=', $from->toDateString())
            ->where('transaction_date', '<', $today->addDay()->toDateString())
            ->select('type', 'transaction_date', 'amount')
            ->get()
            ->each(function ($row) use (&$series, $interval): void {
                $key = substr($row->transaction_date, 0, $interval === 'day' ? 10 : 7);

                if (isset($series[$key])) {
                    $series[$key][$row->type] += (int) $row->amount;
                }
            });

        $buckets = [];
        foreach ($series as $key => $amounts) {
            $buckets[] = [
                'period' => $key,
                'income' => (string) $amounts['income'],
                'expense' => (string) $amounts['expense'],
            ];
        }

        return [
            'period' => $period,
            'interval' => $interval,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'series' => $buckets,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function expenseBreakdown(
        User $user,
        CarbonImmutable $today
    ): array {
        $rows = DB::table('transactions')
            ->leftJoin('categories', function ($join) {
                $join->on(
                    'categories.id',
                    '=',
                    'transactions.category_id'
                )->on(
                    'categories.user_id',
                    '=',
                    'transactions.user_id'
                );
            })
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->where(
                'transactions.transaction_date',
                '>=',
                $today->startOfMonth()->toDateString()
            )
            ->where(
                'transactions.transaction_date',
                '<',
                $today->addDay()->toDateString()
            )
            ->groupBy(
                'categories.id',
                'categories.name'
            )
            ->orderByDesc('amount')
            ->orderBy('categories.id')
            ->selectRaw(<<<'SQL'
            categories.id AS category_id,
            COALESCE(categories.name, 'Tanpa Kategori') AS name,
            SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount
            SQL)
            ->get();

        $total = (int) $rows->sum(
            fn ($row) => (int) $row->amount
        );

        return [
            'period' => 'month_to_date',
            'total_amount' => (string) $total,
            'categories' => $rows->map(fn ($row) => [
                'category_id' => $row->category_id === null
                    ? null
                    : (int) $row->category_id,
                'name' => $row->name,
                'amount' => (string) (int) $row->amount,
                'percentage' => round(
                    $total > 0
                        ? ((int) $row->amount / $total) * 100
                        : 0,
                    2
                ),
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recentTransactions(
        User $user,
        CarbonImmutable $today
    ): array {
        return $user->transactions()
            ->with(['category:id,name,icon', 'savingsGoal:id,name'])
            ->where('transaction_date', '<', $today->addDay()->toDateString())
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (Transaction $transaction) => [
                'id' => $transaction->id,
                'transaction_date' => $transaction->transaction_date->toDateString(),
                'type' => $transaction->type,
                'saving_action' => $transaction->saving_action,
                'description' => $transaction->description,
                'amount' => (string) $transaction->amount,
                'category' => $transaction->category ? [
                    'id' => $transaction->category->id,
                    'name' => $transaction->category->name,
                    'icon' => $transaction->category->icon,
                ] : null,
                'savings_goal' => $transaction->savingsGoal ? [
                    'id' => $transaction->savingsGoal->id,
                    'name' => $transaction->savingsGoal->name,
                ] : null,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function savingsGoal(Collection $goals): ?array
    {
        // Incomplete goals win over completed ones. Among equals, deadline
        // order already puts overdue goals first, then the nearest deadline,
        // and goals without a deadline last.
        $incomplete = $goals->filter(
            fn ($goal) => (int) $goal->accumulated_amount < (int) $goal->target_amount
        );
        $goal = ($incomplete->isNotEmpty() ? $incomplete : $goals)->first();

        if (! $goal) {
            return null;
        }

        $accumulated = (int) $goal->accumulated_amount;

        return [
            'id' => $goal->id,
            'name' => $goal->name,
            'icon' => $goal->icon,
            'target_amount' => (string) $goal->target_amount,
            'accumulated_amount' => (string) $accumulated,
            'remaining_amount' => (string) max($goal->target_amount - $accumulated, 0),
            'progress_percentage' => min(
                round($accumulated / $goal->target_amount * 100, 2),
                100
            ),
            'deadline' => $goal->deadline?->toDateString(),
        ];
    }

    /**
     * Active goals with their accumulated saving balance, in dashboard
     * priority order. Archived and paused goals are excluded.
     */
    private function activeGoalsWithBalance(User $user, CarbonImmutable $today): Collection
    {
        $totals = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'saving')
            ->where('transaction_date', '<', $today->addDay()->toDateString())
            ->groupBy('savings_goal_id')
            ->select('savings_goal_id')
            ->selectRaw("COALESCE(SUM(CASE WHEN saving_action = 'deposit' THEN CAST(amount AS DECIMAL(20, 0)) ELSE -CAST(amount AS DECIMAL(20, 0)) END), 0) AS accumulated_amount");

        return $user->savingsGoals()
            ->leftJoinSub($totals, 'goal_totals', function ($join) {
                $join->on('goal_totals.savings_goal_id', '=', 'savings_goals.id');
            })
            ->where('savings_goals.status', 'active')
            ->select('savings_goals.*')
            ->selectRaw('COALESCE(goal_totals.accumulated_amount, 0) AS accumulated_amount')
            ->orderByRaw('savings_goals.deadline IS NULL')
            ->orderBy('savings_goals.deadline')
            ->orderBy('savings_goals.id')
            ->get();
    }

    /**
     * Build the single most relevant insight for the dashboard.
     *
     * Candidates are ranked; the first one wins. A candidate is only created
     * when its data exists, so no comparison or warning is invented.
     *
     * @param  array<string, mixed>  $monthlySummary
     * @param  Collection<int, SavingsGoal>  $goals
     * @return array<string, mixed>|null
     */
    private function insight(
        User $user,
        CarbonImmutable $today,
        array $monthlySummary,
        Collection $goals
    ): ?array {
        if (! $user->transactions()->exists()) {
            return $this->makeInsight(
                'no_transactions',
                'Belum ada transaksi. Mulai catat pemasukan dan pengeluaran agar insight keuanganmu muncul.'
            );
        }

        $candidates = array_filter([
            $this->cashFlowInsight($monthlySummary),
            $this->budgetInsight($user, $today),
            $this->savingsGoalInsight($goals, $today),
            $this->expenseComparisonInsight($monthlySummary),
            $this->expenseCategoryIncreaseInsight($user, $today),
        ]);

        if ($candidates === []) {
            return null;
        }

        usort(
            $candidates,
            fn (array $a, array $b) => $a['priority'] <=> $b['priority']
        );

        return $candidates[0]['insight'];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function makeInsight(string $type, string $message, array $extra = []): array
    {
        return array_merge([
            'type' => $type,
            'message' => $message,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{priority: int, insight: array<string, mixed>}
     */
    private function priorityInsight(
        int $priority,
        string $type,
        string $message,
        array $extra = []
    ): array {
        return [
            'priority' => $priority,
            'insight' => $this->makeInsight($type, $message, $extra),
        ];
    }

    /**
     * @param  array<string, mixed>  $monthlySummary
     * @return array{priority: int, insight: array<string, mixed>}|null
     */
    private function cashFlowInsight(array $monthlySummary): ?array
    {
        $income = (int) $monthlySummary['income']['amount'];
        $expense = (int) $monthlySummary['expense']['amount'];

        if ($income === 0 && $expense === 0) {
            return null;
        }

        $net = $income - $expense;

        $payload = [
            'income' => (string) $income,
            'expense' => (string) $expense,
            'net_amount' => (string) $net,
            'period' => $monthlySummary['period'],
        ];

        if ($net < 0) {
            return $this->priorityInsight(
                10,
                'cash_flow_negative',
                'Arus kas bulan ini negatif. Pengeluaran lebih besar '
                    .$this->rupiah(abs($net)).' daripada pemasukan.',
                $payload
            );
        }

        if ($net > 0) {
            return $this->priorityInsight(
                70,
                'cash_flow_positive',
                'Arus kas bulan ini positif. Pemasukan lebih besar '
                    .$this->rupiah($net).' daripada pengeluaran.',
                $payload
            );
        }

        return $this->priorityInsight(
            78,
            'cash_flow_balanced',
            'Pemasukan dan pengeluaran bulan ini seimbang.',
            $payload
        );
    }

    /**
     * @return array{priority: int, insight: array<string, mixed>}|null
     */
    private function budgetInsight(User $user, CarbonImmutable $today): ?array
    {
        $budgets = $user->budgets()
            ->with('category:id,name')
            ->where('period_start', '<=', $today->toDateString())
            ->where('period_end', '>=', $today->toDateString())
            ->get();

        if ($budgets->isEmpty()) {
            return null;
        }

        $usage = app(BudgetUsageService::class)->forBudgets($budgets, $user->id);

        $items = $budgets->map(function (Budget $budget) use ($usage): array {
            $row = $usage[(int) $budget->id] ?? null;

            return [
                'id' => (int) $budget->id,
                'name' => $budget->scope === 'category'
                    ? ($budget->category?->name ?? $budget->name)
                    : $budget->name,
                'scope' => $budget->scope,
                'amount_limit' => (int) $budget->amount_limit,
                'spent_amount' => (int) ($row['spent_amount'] ?? 0),
                'usage_percentage' => (float) ($row['usage_percentage'] ?? 0),
            ];
        });

        $over = $items
            ->filter(fn (array $item) => $item['usage_percentage'] > 100)
            ->sortByDesc('usage_percentage')
            ->first();

        if ($over) {
            return $this->priorityInsight(
                20,
                'budget_over',
                'Anggaran '.$over['name'].' sudah terlampaui ('
                    .$this->percentLabel($over['usage_percentage']).'% terpakai).',
                $this->budgetPayload($over)
            );
        }

        $near = $items
            ->filter(fn (array $item) => $item['usage_percentage'] >= 80)
            ->sortByDesc('usage_percentage')
            ->first();

        if ($near) {
            return $this->priorityInsight(
                40,
                'budget_near',
                'Anggaran '.$near['name'].' hampir habis ('
                    .$this->percentLabel($near['usage_percentage']).'% terpakai).',
                $this->budgetPayload($near)
            );
        }

        $summary = $items->firstWhere('scope', 'overall')
            ?? $items->sortByDesc('usage_percentage')->first();

        return $this->priorityInsight(
            80,
            'budget_controlled',
            'Penggunaan anggaran masih terkendali ('
                .$this->percentLabel($summary['usage_percentage']).'% terpakai).',
            $this->budgetPayload($summary)
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function budgetPayload(array $item): array
    {
        return [
            'budget_id' => $item['id'],
            'budget_name' => $item['name'],
            'scope' => $item['scope'],
            'amount_limit' => (string) $item['amount_limit'],
            'spent_amount' => (string) $item['spent_amount'],
            'usage_percentage' => $item['usage_percentage'],
        ];
    }

    /**
     * @param  Collection<int, SavingsGoal>  $goals
     * @return array{priority: int, insight: array<string, mixed>}|null
     */
    private function savingsGoalInsight(Collection $goals, CarbonImmutable $today): ?array
    {
        if ($goals->isEmpty()) {
            return $this->priorityInsight(
                90,
                'savings_goal_none',
                'Belum ada target tabungan aktif. Buat target agar kamu punya arah menabung.'
            );
        }

        $items = $goals->map(function ($goal): array {
            $target = (int) $goal->target_amount;
            $accumulated = (int) $goal->accumulated_amount;

            return [
                'id' => (int) $goal->id,
                'name' => $goal->name,
                'target_amount' => $target,
                'accumulated_amount' => $accumulated,
                'progress_percentage' => $target > 0
                    ? min(round($accumulated / $target * 100, 2), 100)
                    : 0.0,
                'deadline' => $goal->deadline?->toDateString(),
            ];
        });

        $todayDate = $today->toDateString();

        $overdue = $items
            ->filter(fn (array $item) => $item['deadline'] !== null
                && $item['deadline'] < $todayDate
                && $item['progress_percentage'] < 100)
            ->sortBy('deadline')
            ->first();

        if ($overdue) {
            return $this->priorityInsight(
                30,
                'savings_goal_overdue',
                'Target '.$overdue['name'].' belum tercapai padahal tenggat sudah lewat.',
                $this->goalPayload($overdue)
            );
        }

        $completed = $items->filter(
            fn (array $item) => $item['progress_percentage'] >= 100
        );

        if ($completed->count() === $items->count()) {
            return $this->priorityInsight(
                60,
                'savings_goals_completed',
                'Semua target tabungan sudah tercapai. Pertahankan kebiasaan menabungmu.'
            );
        }

        if ($completed->isNotEmpty()) {
            $goal = $completed->sortByDesc('progress_percentage')->first();

            return $this->priorityInsight(
                62,
                'savings_goal_reached',
                'Target '.$goal['name'].' sudah mencapai 100%.',
                $this->goalPayload($goal)
            );
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function goalPayload(array $item): array
    {
        return [
            'goal_id' => $item['id'],
            'goal_name' => $item['name'],
            'target_amount' => (string) $item['target_amount'],
            'accumulated_amount' => (string) $item['accumulated_amount'],
            'progress_percentage' => $item['progress_percentage'],
            'deadline' => $item['deadline'],
        ];
    }

    /**
     * @param  array<string, mixed>  $monthlySummary
     * @return array{priority: int, insight: array<string, mixed>}|null
     */
    private function expenseComparisonInsight(array $monthlySummary): ?array
    {
        $expense = $monthlySummary['expense'];
        $current = (int) $expense['amount'];
        $previous = (int) $expense['previous_amount'];
        $percent = $expense['change_percent'];

        if ($previous <= 0 || $percent === null) {
            return null;
        }

        $payload = [
            'current_amount' => (string) $current,
            'previous_amount' => (string) $previous,
            'change_amount' => (string) ($current - $previous),
            'change_percent' => $percent,
            'period' => $monthlySummary['period'],
            'comparison_period' => $monthlySummary['comparison_period'],
        ];

        if ($percent >= 10) {
            return $this->priorityInsight(
                55,
                'expense_increase',
                'Pengeluaran bulan ini meningkat '
                    .$this->percentLabel($percent)
                    .'% dibanding periode yang sama bulan lalu.',
                $payload
            );
        }

        if ($percent <= -10) {
            return $this->priorityInsight(
                65,
                'expense_decrease',
                'Pengeluaran bulan ini turun '
                    .$this->percentLabel(abs($percent))
                    .'% dibanding periode yang sama bulan lalu.',
                $payload
            );
        }

        return null;
    }

    /**
     * @return array{priority: int, insight: array<string, mixed>}|null
     */
    private function expenseCategoryIncreaseInsight(
        User $user,
        CarbonImmutable $today
    ): ?array {
        $weekStart = $today->startOfWeek(CarbonImmutable::MONDAY);
        $previousWeekStart = $weekStart->subDays(7);
        $previousWeekEnd = $today->subDays(7);

        $current = $this->expenseByCategory($user, $weekStart, $today);
        $previous = $this->expenseByCategory($user, $previousWeekStart, $previousWeekEnd);

        $best = null;

        foreach ($current as $categoryId => $category) {
            $before = $previous[$categoryId]['amount'] ?? 0;
            $change = $category['amount'] - $before;

            if ($before > 0 && $change > 0 && ($best === null || $change > $best['change_amount'])) {
                $best = [
                    'category_id' => $categoryId === 'uncategorized'
                        ? null
                        : (int) $categoryId,
                    'name' => $category['name'],
                    'current' => $category['amount'],
                    'previous' => $before,
                    'change_amount' => $change,
                ];
            }
        }

        if ($best === null) {
            return null;
        }

        $percent = round($best['change_amount'] / $best['previous'] * 100, 2);

        return $this->priorityInsight(
            50,
            'expense_category_increase',
            "Pengeluaran kategori {$best['name']} meningkat "
                .$this->percentLabel($percent)
                .'% dibandingkan minggu lalu.',
            [
                'category' => [
                    'id' => $best['category_id'],
                    'name' => $best['name'],
                ],
                'current_amount' => (string) $best['current'],
                'previous_amount' => (string) $best['previous'],
                'change_amount' => (string) $best['change_amount'],
                'change_percent' => $percent,
                'period' => [
                    'start_date' => $weekStart->toDateString(),
                    'end_date' => $today->toDateString(),
                ],
                'comparison_period' => [
                    'start_date' => $previousWeekStart->toDateString(),
                    'end_date' => $previousWeekEnd->toDateString(),
                ],
            ]
        );
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * @return array<int, array{name: string, amount: int}>
     */
    /**
     * @return array<int|string, array{name: string, amount: int}>
     */
    private function expenseByCategory(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        return DB::table('transactions')
            ->leftJoin('categories', function ($join) {
                $join->on(
                    'categories.id',
                    '=',
                    'transactions.category_id'
                )->on(
                    'categories.user_id',
                    '=',
                    'transactions.user_id'
                );
            })
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->where(
                'transactions.transaction_date',
                '>=',
                $from->toDateString()
            )
            ->where(
                'transactions.transaction_date',
                '<',
                $to->addDay()->toDateString()
            )
            ->groupBy(
                'categories.id',
                'categories.name'
            )
            ->orderBy('categories.id')
            ->selectRaw(<<<'SQL'
            categories.id AS category_id,
            COALESCE(categories.name, 'Tanpa Kategori') AS name,
            SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount
            SQL)
            ->get()
            ->mapWithKeys(function ($row) {
                $key = $row->category_id === null
                    ? 'uncategorized'
                    : (int) $row->category_id;

                return [
                    $key => [
                        'name' => $row->name,
                        'amount' => (int) $row->amount,
                    ],
                ];
            })
            ->all();
    }

    private function percentLabel(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }
}
