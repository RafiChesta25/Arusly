<?php

namespace App\Services;

use App\Models\User;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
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

        return [
            'data' => [
                'user' => [
                    'name' => $user->name,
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
                'monthly_summary' => $this->monthlySummary($user, $today, $previousAsOf),
                'chart' => $this->chart($user, $chartPeriod, $today),
                'expense_breakdown' => $this->expenseBreakdown($user, $today),
                'recent_transactions' => $this->recentTransactions($user, $today),
                'savings_goal' => $this->savingsGoal($user, $today),
                'insight' => $this->insight($user, $today),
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
    private function expenseBreakdown(User $user, CarbonImmutable $today): array
    {
        $rows = DB::table('transactions')
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->where('transactions.transaction_date', '>=', $today->startOfMonth()->toDateString())
            ->where('transactions.transaction_date', '<', $today->addDay()->toDateString())
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('amount')
            ->orderBy('categories.id')
            ->selectRaw('categories.id AS category_id, categories.name AS name, SUM(transactions.amount) AS amount')
            ->get();

        $total = (int) $rows->sum('amount');

        return [
            'period' => 'month_to_date',
            'total_amount' => (string) $total,
            'categories' => $rows->map(fn ($row) => [
                'category_id' => (int) $row->category_id,
                'name' => $row->name,
                'amount' => (string) (int) $row->amount,
                'percentage' => round($total > 0 ? $row->amount / $total * 100 : 0, 2),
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
    private function savingsGoal(User $user,CarbonImmutable $today): ?array
    {
        $goal = $user->savingsGoals()
            ->where('status', 'active')
            ->orderByRaw('deadline IS NULL')
            ->orderBy('deadline')
            ->orderBy('id')
            ->first();

        if (! $goal) {
            return null;
        }

        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('savings_goal_id', $goal->id)
            ->where('transaction_date', '<=', $today->toDateString())
            ->selectRaw("COALESCE(SUM(CASE WHEN saving_action = 'deposit' THEN CAST(amount AS DECIMAL(20, 0)) ELSE -CAST(amount AS DECIMAL(20, 0)) END), 0) AS balance")
            ->first();

        $accumulated = (int) $row->balance;

        return [
            'id' => $goal->id,
            'name' => $goal->name,
            'target_amount' => (string) $goal->target_amount,
            'accumulated_amount' => (string) $accumulated,
            'remaining_amount' => (string) max($goal->target_amount - $accumulated, 0),
            'progress_percentage' => round($accumulated / $goal->target_amount * 100, 2),
            'deadline' => $goal->deadline?->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function insight(User $user, CarbonImmutable $today): ?array
    {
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
                    'category_id' => $categoryId,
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

        return [
            'type' => 'expense_category_increase',
            'message' => "Pengeluaran kategori {$best['name']} meningkat {$this->percentLabel($percent)}% dibandingkan minggu lalu.",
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
        ];
    }

    /**
     * @return array<int, array{name: string, amount: int}>
     */
    private function expenseByCategory(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::table('transactions')
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->where('transactions.user_id', $user->id)
            ->where('transactions.type', 'expense')
            ->where('transactions.transaction_date', '>=', $from->toDateString())
            ->where('transactions.transaction_date', '<', $to->addDay()->toDateString())
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.id')
            ->selectRaw('categories.id AS category_id, categories.name AS name, SUM(transactions.amount) AS amount')
            ->get()
            ->mapWithKeys(fn ($row) => [
                (int) $row->category_id => ['name' => $row->name, 'amount' => (int) $row->amount],
            ])
            ->all();
    }

    /**
     * @return string
     */
    private function percentLabel(float $percent): string
    {
        return rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.');
    }
}
