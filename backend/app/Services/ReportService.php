<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ReportService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Ringkasan periode beserta perbandingan periode sebelumnya.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user, array $filters = []): array
    {
        [$from, $to, $hasCustomPeriod] = $this->resolvePeriod($filters);

        [$previousFrom, $previousTo] = $this->comparisonPeriod(
            $from,
            $to,
            $hasCustomPeriod
        );

        $current = $this->periodTotals($user, $from, $to);
        $previous = $this->periodTotals($user, $previousFrom, $previousTo);

        $currentBalance = $this->balanceAsOf($user, $to);
        $previousBalance = $this->balanceAsOf($user, $previousTo);

        return [
            'period' => $this->periodPayload($from, $to),
            'comparison_period' => $this->periodPayload(
                $previousFrom,
                $previousTo
            ),
            'summary' => [
                'total_income' => $this->comparison(
                    $current['income'],
                    $previous['income']
                ),
                'total_expense' => $this->comparison(
                    $current['expense'],
                    $previous['expense']
                ),
                'ending_balance' => $this->comparison(
                    $currentBalance,
                    $previousBalance
                ),
                'transaction_count' => $this->countComparison(
                    $current['count'],
                    $previous['count']
                ),
            ],
        ];
    }

    /**
     * Seri pemasukan dan pengeluaran tanpa transaksi tabungan.
     *
     * @return array<string, mixed>
     */
    public function trends(User $user, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $periodDays = (int) $from->diffInDays($to) + 1;

        $interval = match (true) {
            $periodDays <= 14 => 'day',
            $periodDays <= 90 => 'week',
            default => 'month',
        };

        $firstBucket = match ($interval) {
            'day' => $from->startOfDay(),
            'week' => $from->startOfWeek(1),
            default => $from->startOfMonth(),
        };

        $lastBucket = match ($interval) {
            'day' => $to->startOfDay(),
            'week' => $to->startOfWeek(1),
            default => $to->startOfMonth(),
        };

        $series = [];

        for (
            $cursor = $firstBucket;
            $cursor->lessThanOrEqualTo($lastBucket);
        ) {
            $key = $interval === 'month'
                ? $cursor->format('Y-m')
                : $cursor->toDateString();

            $series[$key] = [
                'period' => $key,
                'income' => 0,
                'expense' => 0,
            ];

            $cursor = match ($interval) {
                'day' => $cursor->addDay(),
                'week' => $cursor->addWeek(),
                default => $cursor->addMonth(),
            };
        }

        $transactions = DB::table('transactions')
            ->where('user_id', $user->id)
            ->whereIn('type', ['income', 'expense'])
            ->where('transaction_date', '>=', $from->toDateString())
            ->where(
                'transaction_date',
                '<',
                $to->addDay()->toDateString()
            )
            ->get(['type', 'transaction_date', 'amount']);

        foreach ($transactions as $transaction) {
            $date = CarbonImmutable::parse(
                $transaction->transaction_date,
                self::TZ
            );

            $key = match ($interval) {
                'day' => $date->toDateString(),
                'week' => $date->startOfWeek(1)->toDateString(),
                default => $date->format('Y-m'),
            };

            if (isset($series[$key])) {
                $series[$key][$transaction->type] +=
                    (int) $transaction->amount;
            }
        }

        return [
            'period' => $this->periodPayload($from, $to),
            'interval' => $interval,
            'series' => array_values(array_map(
                fn (array $item) => [
                    'period' => $item['period'],
                    'income' => (string) $item['income'],
                    'expense' => (string) $item['expense'],
                ],
                $series
            )),
        ];
    }

    /**
     * Rincian pengeluaran per kategori, termasuk tanpa kategori.
     *
     * @return array<string, mixed>
     */
    public function expenseCategories(
        User $user,
        array $filters = []
    ): array {
        [$from, $to] = $this->resolvePeriod($filters);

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
            ->selectRaw(<<<'SQL'
                categories.id AS category_id,
                COALESCE(categories.name, 'Tanpa Kategori') AS name,
                categories.icon AS icon,
                SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount,
                COUNT(*) AS transaction_count
                SQL)
            ->get();

        $total = (int) $rows->sum(fn ($row) => (int) $row->amount);

        return [
            'period' => $this->periodPayload($from, $to),
            'total_amount' => (string) $total,
            'categories' => $rows
                ->sortByDesc(fn ($row) => (int) $row->amount)
                ->values()
                ->map(function ($row) use ($total) {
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
                })
                ->all(),
        ];
    }

    /**
     * Rincian kategori pemasukan dan pengeluaran, dipisahkan per tipe.
     *
     * @return array<string, mixed>
     */
    public function categories(User $user, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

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
            ->whereIn('transactions.type', ['income', 'expense'])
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
                'transactions.type',
                'categories.id',
                'categories.name',
                'categories.icon'
            )
            ->selectRaw(<<<'SQL'
                transactions.type AS type,
                categories.id AS category_id,
                COALESCE(categories.name, 'Tanpa Kategori') AS name,
                categories.icon AS icon,
                SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount,
                COUNT(*) AS transaction_count
                SQL)
            ->get();

        $totals = [
            'income' => 0,
            'expense' => 0,
        ];

        foreach ($rows as $row) {
            $totals[$row->type] += (int) $row->amount;
        }

        $categories = $rows
            ->sort(function ($a, $b) {
                if ($a->type !== $b->type) {
                    return $a->type === 'expense' ? -1 : 1;
                }

                return (int) $b->amount <=> (int) $a->amount;
            })
            ->values()
            ->map(function ($row) use ($totals) {
                $amount = (int) $row->amount;
                $typeTotal = $totals[$row->type];

                return [
                    'type' => $row->type,
                    'category_id' => $row->category_id === null
                        ? null
                        : (int) $row->category_id,
                    'name' => $row->name,
                    'icon' => $row->icon,
                    'amount' => (string) $amount,
                    'transaction_count' => (int) $row->transaction_count,
                    'percentage' => round(
                        $typeTotal > 0 ? $amount / $typeTotal * 100 : 0,
                        2
                    ),
                ];
            })
            ->all();

        return [
            'period' => $this->periodPayload($from, $to),
            'totals' => [
                'income' => (string) $totals['income'],
                'expense' => (string) $totals['expense'],
            ],
            'categories' => $categories,
        ];
    }

    /**
     * Enam bulan terakhir sampai bulan acuan end_date.
     *
     * @return array<string, mixed>
     */
    public function monthly(User $user, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $lastMonth = $to->startOfMonth();
        $firstMonth = $lastMonth->subMonthsNoOverflow(5);

        $previousCumulative = $this->cumulativeTotals(
            $user,
            $firstMonth->subDay()
        );

        $months = [];

        for (
            $month = $firstMonth;
            $month->lessThanOrEqualTo($lastMonth);
            $month = $month->addMonth()
        ) {
            $bucketEnd = $month->isSameMonth($lastMonth)
                ? $to
                : $month->endOfMonth();

            $cumulative = $this->cumulativeTotals($user, $bucketEnd);

            $months[] = [
                'period' => $month->format('Y-m'),
                'income' => (string) (
                    $cumulative['income'] - $previousCumulative['income']
                ),
                'expense' => (string) (
                    $cumulative['expense'] - $previousCumulative['expense']
                ),
                'balance' => (string) $cumulative['balance'],
            ];

            $previousCumulative = $cumulative;
        }

        return [
            'period' => $this->periodPayload($from, $to),
            'months' => array_reverse($months),
        ];
    }

    /**
     * Lima tahun terakhir sampai tahun acuan end_date.
     *
     * @return array<string, mixed>
     */
    public function yearly(User $user, array $filters = []): array
    {
        [$from, $to] = $this->resolvePeriod($filters);

        $lastYear = $to->year;
        $firstYear = $lastYear - 4;

        $previousCumulative = $this->cumulativeTotals(
            $user,
            CarbonImmutable::create($firstYear, 1, 1, 0, 0, 0, self::TZ)
                ->subDay()
        );

        $years = [];

        for ($year = $firstYear; $year <= $lastYear; $year++) {
            $bucketEnd = $year === $lastYear
                ? $to
                : CarbonImmutable::create(
                    $year,
                    12,
                    31,
                    0,
                    0,
                    0,
                    self::TZ
                );

            $cumulative = $this->cumulativeTotals($user, $bucketEnd);

            $years[] = [
                'year' => $year,
                'income' => (string) (
                    $cumulative['income'] - $previousCumulative['income']
                ),
                'expense' => (string) (
                    $cumulative['expense'] - $previousCumulative['expense']
                ),
                'balance' => (string) $cumulative['balance'],
            ];

            $previousCumulative = $cumulative;
        }

        return [
            'period' => $this->periodPayload($from, $to),
            'years' => array_reverse($years),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: bool}
     */
    private function resolvePeriod(array $filters): array
    {
        $hasCustomPeriod = isset(
            $filters['start_date'],
            $filters['end_date']
        );

        if ($hasCustomPeriod) {
            return [
                CarbonImmutable::createFromFormat(
                    '!Y-m-d',
                    $filters['start_date'],
                    self::TZ
                ),
                CarbonImmutable::createFromFormat(
                    '!Y-m-d',
                    $filters['end_date'],
                    self::TZ
                ),
                true,
            ];
        }

        $today = CarbonImmutable::now(self::TZ)->startOfDay();

        return [$today->startOfMonth(), $today, false];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function comparisonPeriod(
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $hasCustomPeriod
    ): array {
        $isFullCalendarMonth = $from->day === 1
            && $to->day === $to->daysInMonth
            && $from->format('Y-m') === $to->format('Y-m');

        if ($isFullCalendarMonth) {
            $previousFrom = $from->subMonthNoOverflow()->startOfMonth();

            return [$previousFrom, $previousFrom->endOfMonth()];
        }

        if (! $hasCustomPeriod) {
            return [
                $from->subMonthNoOverflow(),
                $to->subMonthNoOverflow(),
            ];
        }

        $previousTo = $from->subDay();
        $periodDays = (int) $from->diffInDays($to) + 1;

        return [$previousTo->subDays($periodDays - 1), $previousTo];
    }

    /**
     * @return array{income: int, expense: int, count: int}
     */
    private function periodTotals(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('transaction_date', '>=', $from->toDateString())
            ->where(
                'transaction_date',
                '<',
                $to->addDay()->toDateString()
            )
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
                ) AS expense,

                COUNT(*) AS transaction_count
                SQL)
            ->first();

        return [
            'income' => (int) $row->income,
            'expense' => (int) $row->expense,
            'count' => (int) $row->transaction_count,
        ];
    }

    /**
     * Saldo kumulatif sampai tanggal akhir (inklusif).
     */
    private function balanceAsOf(
        User $user,
        CarbonImmutable $to
    ): int {
        return $this->cumulativeTotals($user, $to)['balance'];
    }

    /**
     * @return array{
     *     income: int,
     *     expense: int,
     *     deposits: int,
     *     withdrawals: int,
     *     balance: int
     * }
     */
    private function cumulativeTotals(
        User $user,
        CarbonImmutable $to
    ): array {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where(
                'transaction_date',
                '<',
                $to->addDay()->toDateString()
            )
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
                ) AS expense,

                COALESCE(
                    SUM(
                        CASE
                            WHEN type = 'saving' AND saving_action = 'deposit'
                            THEN CAST(amount AS DECIMAL(20, 0))
                            ELSE 0 END
                    ), 0
                ) AS deposits,

                COALESCE(
                    SUM(
                        CASE
                            WHEN type = 'saving' AND saving_action = 'withdrawal'
                            THEN CAST(amount AS DECIMAL(20, 0))
                            ELSE 0 END
                    ), 0
                ) AS withdrawals
                SQL)
            ->first();

        $income = (int) $row->income;
        $expense = (int) $row->expense;
        $deposits = (int) $row->deposits;
        $withdrawals = (int) $row->withdrawals;

        return [
            'income' => $income,
            'expense' => $expense,
            'deposits' => $deposits,
            'withdrawals' => $withdrawals,
            'balance' => $income - $expense - $deposits + $withdrawals,
        ];
    }

    /**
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
            'trend' => $this->trend($change),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function countComparison(int $current, int $previous): array
    {
        $change = $current - $previous;

        return [
            'count' => $current,
            'previous_count' => $previous,
            'change_count' => $change,
            'change_percent' => $previous > 0
                ? round($change / $previous * 100, 2)
                : null,
            'trend' => $this->trend($change),
        ];
    }

    private function trend(int $change): string
    {
        return match (true) {
            $change > 0 => 'increased',
            $change < 0 => 'decreased',
            default => 'unchanged',
        };
    }

    /**
     * @return array{start_date: string, end_date: string, days: int}
     */
    private function periodPayload(
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        return [
            'start_date' => $from->toDateString(),
            'end_date' => $to->toDateString(),
            'days' => (int) $from->diffInDays($to) + 1,
        ];
    }
}
