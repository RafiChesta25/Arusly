<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AnalysisService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Build analysis summary for the authenticated user.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        $today = CarbonImmutable::now(self::TZ)->startOfDay();

        if (isset($filters['start_date'], $filters['end_date'])) {
            $from = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['start_date'],
                self::TZ
            );

            $to = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['end_date'],
                self::TZ
            );
        } else {
            $from = $today->startOfMonth();
            $to = $today;
        }

        // The comparison period has the same number of calendar days.
        $periodDays = (int) $from->diffInDays($to) + 1;

        $hasCustomPeriod = isset(
            $filters['start_date'],
            $filters['end_date']
        );

        if ($hasCustomPeriod) {
            $from = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['start_date'],
                self::TZ
            );

            $to = CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $filters['end_date'],
                self::TZ
            );
        } else {
            $from = $today->startOfMonth();
            $to = $today;
        }

        $periodDays = (int) $from->diffInDays($to) + 1;

        if ($hasCustomPeriod) {
            $previousTo = $from->subDay();
            $previousFrom = $previousTo->subDays($periodDays - 1);
        } else {
            $previousFrom = $from->subMonthNoOverflow();
            $previousTo = $to->subMonthNoOverflow();
        }

        $currentTotals = $this->totals($user, $from, $to);
        $previousTotals = $this->totals(
            $user,
            $previousFrom,
            $previousTo
        );

        $expenseBreakdown = $this->expenseBreakdown(
            $user,
            $from,
            $to
        );

        return [
            'period' => [
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'days' => $periodDays,
            ],

            'comparison_period' => [
                'start_date' => $previousFrom->toDateString(),
                'end_date' => $previousTo->toDateString(),
            ],

            'summary' => [
                'total_income' => $this->comparison(
                    $currentTotals['income'],
                    $previousTotals['income']
                ),

                'total_expense' => $this->comparison(
                    $currentTotals['expense'],
                    $previousTotals['expense']
                ),

                'net_cash_flow' => (string) (
                    $currentTotals['income'] - $currentTotals['expense']
                ),
            ],

            'expense_breakdown' => $expenseBreakdown,

            'monthly_comparison' => $this->monthlyComparison(
                $user,
                $to
            ),

            'insight' => $this->expenseInsight(
                $user,
                $from,
                $to,
                $previousFrom,
                $previousTo
            ),
        ];
    }

    /**
     * Aggregate income and expenses for a date range.
     *
     * Saving transfers are intentionally excluded.
     *
     * @return array{income: int, expense: int}
     */
    private function totals(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereIn('type', ['income', 'expense'])
            ->where('transaction_date', '>=', $from->toDateString())
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->selectRaw(<<<'SQL'
                COALESCE(
                    SUM(
                        CASE WHEN type = 'income'
                        THEN CAST(amount AS DECIMAL(20, 0))
                        ELSE 0 END
                    ), 0
                ) AS income,

                COALESCE(
                    SUM(
                        CASE WHEN type = 'expense'
                        THEN CAST(amount AS DECIMAL(20, 0))
                        ELSE 0 END
                    ), 0
                ) AS expense
                SQL)
            ->first();

        return [
            'income' => (int) $row->income,
            'expense' => (int) $row->expense,
        ];
    }

    /**
     * Calculate current versus previous period.
     *
     * @return array<string, mixed>
     */
    private function comparison(int $current, int $previous): array
    {
        $change = $current - $previous;

        return [
            'amount' => (string) $current,
            'previous_amount' => (string) $previous,
            'change_amount' => (string) $change,
            'change_percent' => $previous > 0
                ? round($change / $previous * 100, 2)
                : null,
            'trend' => match (true) {
                $change > 0 => 'increased',
                $change < 0 => 'decreased',
                default => 'unchanged',
            },
        ];
    }

    /**
     * Aggregate expenses by category.
     *
     * Historical transactions remain included even when their category
     * is currently inactive.
     *
     * @return array<string, mixed>
     */
    private function expenseBreakdown(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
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
                $from->toDateString()
            )
            ->where(
                'transactions.transaction_date',
                '<',
                $to->addDay()->toDateString()
            )
            ->groupBy(
                'categories.id',
                'categories.name',
                'categories.icon'
            )
            ->orderByDesc('amount')
            ->orderBy('categories.id')
            ->selectRaw(<<<'SQL'
            categories.id AS category_id,
            COALESCE(categories.name, 'Tanpa Kategori') AS name,
            categories.icon AS icon,
            SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount,
            COUNT(*) AS transaction_count
            SQL)
            ->get();

        $total = (int) $rows->sum(
            fn ($row) => (int) $row->amount
        );

        return [
            'total_amount' => (string) $total,

            'categories' => $rows->map(function ($row) use ($total) {
                $amount = (int) $row->amount;

                return [
                    'category_id' => $row->category_id === null
                        ? null
                        : (int) $row->category_id,
                    'name' => $row->name,
                    'icon' => $row->icon,
                    'amount' => (string) $amount,
                    'transaction_count' => (int) $row->transaction_count,
                    'percentage' => round(
                        $total > 0 ? $amount / $total * 100 : 0,
                        2
                    ),
                ];
            })->values()->all(),
        ];
    }

    /**
     * Return monthly income and expense for the latest three months.
     *
     * @return array<string, mixed>
     */
    private function monthlyComparison(
        User $user,
        CarbonImmutable $to
    ): array {
        $chartTo = $to->startOfMonth();
        $chartFrom = $chartTo->subMonths(2);

        $series = [];

        for (
            $month = $chartFrom;
            $month->lessThanOrEqualTo($chartTo);
            $month = $month->addMonth()
        ) {
            $key = $month->format('Y-m');

            $series[$key] = [
                'income' => 0,
                'expense' => 0,
            ];
        }

        $transactions = DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereIn('type', ['income', 'expense'])
            ->where('transaction_date', '>=', $chartFrom->toDateString())
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->get([
                'type',
                'transaction_date',
                'amount',
            ]);

        foreach ($transactions as $transaction) {
            $key = substr($transaction->transaction_date, 0, 7);

            if (isset($series[$key])) {
                $series[$key][$transaction->type] +=
                    (int) $transaction->amount;
            }
        }

        $buckets = [];

        foreach ($series as $period => $amounts) {
            $buckets[] = [
                'period' => $period,
                'income' => (string) $amounts['income'],
                'expense' => (string) $amounts['expense'],
            ];
        }

        return [
            'interval' => 'month',
            'series' => $buckets,
        ];
    }

    /**
     * Find the category with the largest absolute expense increase.
     */
    private function expenseInsight(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $previousFrom,
        CarbonImmutable $previousTo
    ): ?array {
        $current = $this->expenseByCategory($user, $from, $to);

        $previous = $this->expenseByCategory(
            $user,
            $previousFrom,
            $previousTo
        );

        $best = null;

        foreach ($current as $categoryId => $category) {
            $previousAmount = $previous[$categoryId]['amount'] ?? 0;
            $change = $category['amount'] - $previousAmount;

            if ($previousAmount <= 0 || $change <= 0) {
                continue;
            }

            if ($best === null || $change > $best['change_amount']) {
                $best = [
                    'category_id' => $categoryId === 'uncategorized'
                    ? null
                    : (int) $categoryId,
                    'name' => $category['name'],
                    'current_amount' => $category['amount'],
                    'previous_amount' => $previousAmount,
                    'change_amount' => $change,
                ];
            }
        }

        if ($best === null) {
            return null;
        }

        $percentage = round(
            $best['change_amount'] / $best['previous_amount'] * 100,
            2
        );

        return [
            'type' => 'expense_category_increase',

            'message' => sprintf(
                'Pengeluaran kategori %s meningkat %s%% dibandingkan periode sebelumnya.',
                $best['name'],
                $this->percentLabel($percentage)
            ),

            'category' => [
                'id' => $best['category_id'],
                'name' => $best['name'],
            ],

            'current_amount' => (string) $best['current_amount'],
            'previous_amount' => (string) $best['previous_amount'],
            'change_amount' => (string) $best['change_amount'],
            'change_percent' => $percentage,
        ];
    }

    /**
     * Aggregate expense by category for insight comparison.
     *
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

    private function percentLabel(float $percentage): string
    {
        return rtrim(
            rtrim(number_format($percentage, 2, '.', ''), '0'),
            '.'
        );
    }
}
