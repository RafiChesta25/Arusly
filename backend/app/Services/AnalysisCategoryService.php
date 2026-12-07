<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AnalysisCategoryService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Menghasilkan analisis kategori untuk pengguna terautentikasi.
     *
     * @return array<string, mixed>
     */
    public function categories(User $user, array $filters = []): array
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

        $expenseRows = $this->categoryTotals(
            $user,
            'expense',
            $from,
            $to
        );

        $incomeRows = $this->categoryTotals(
            $user,
            'income',
            $from,
            $to
        );

        $expenseTotal = (int) $expenseRows->sum(
            fn ($row) => (int) $row->amount
        );

        $incomeTotal = (int) $incomeRows->sum(
            fn ($row) => (int) $row->amount
        );

        $expenseCategories = $this->formatCategoryRows(
            $expenseRows,
            $expenseTotal
        );

        $incomeCategories = $this->formatCategoryRows(
            $incomeRows,
            $incomeTotal
        );

        $activeCounts = $this->activeCategoryCounts($user);

        $hasCategoryBudgets = DB::table('budgets')
            ->where('user_id', $user->id)
            ->where('scope', 'category')
            ->exists();

        $budgetRows = $this->categoryBudgetTotals(
            $user,
            $from,
            $to
        );

        $budgetBreakdown = $this->buildBudgetBreakdown(
            $expenseCategories,
            $budgetRows,
            $hasCategoryBudgets,
            $from,
            $to
        );

        $suitableBudget = $this->mostSuitableBudget(
            $budgetBreakdown['categories']
        );

        return [
            'period' => [
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'days' => (int) $from->diffInDays($to) + 1,
            ],

            'metrics' => [
                'largest_expense_category' => $expenseCategories[0] ?? null,

                'active_category_count' => [
                    'total' => $activeCounts['total'],
                    'expense' => $activeCounts['expense'],
                    'income' => $activeCounts['income'],
                ],

                'most_suitable_budget' => $suitableBudget,

                'largest_income_category' => $incomeCategories[0] ?? null,
            ],

            'expense_breakdown' => [
                'total_amount' => (string) $expenseTotal,
                'categories' => $expenseCategories,
            ],

            'budget_breakdown' => $budgetBreakdown,

            'income_breakdown' => [
                'total_amount' => (string) $incomeTotal,
                'categories' => $incomeCategories,
            ],
        ];
    }

    /**
     * Mengelompokkan transaksi berdasarkan kategori.
     */
    private function categoryTotals(
        User $user,
        string $type,
        CarbonImmutable $from,
        CarbonImmutable $to
    ) {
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
            ->where('transactions.type', $type)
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
                'categories.icon',
                'categories.is_active'
            )
            ->selectRaw(<<<'SQL'
            categories.id AS category_id,
            COALESCE(categories.name, 'Tanpa Kategori') AS name,
            categories.icon AS icon,
            categories.is_active AS is_active,
            SUM(CAST(transactions.amount AS DECIMAL(20, 0))) AS amount,
            COUNT(transactions.id) AS transaction_count
            SQL)
            ->orderByDesc('amount')
            ->orderBy('categories.id')
            ->get();
    }

    /**
     * Mengubah hasil agregasi menjadi struktur API.
     */
    private function formatCategoryRows($rows, int $total): array
    {
        return $rows->map(function ($row) use ($total) {
            $amount = (int) $row->amount;

            return [
                'category_id' => $row->category_id === null
                    ? null
                    : (int) $row->category_id,
                'name' => $row->name,
                'icon' => $row->icon,
                'is_active' => $row->is_active === null
                    ? null
                    : (bool) $row->is_active,
                'amount' => (string) $amount,
                'transaction_count' => (int) $row->transaction_count,
                'percentage' => round(
                    $total > 0 ? ($amount / $total) * 100 : 0,
                    2
                ),
            ];
        })->all();
    }

    /**
     * Menghitung seluruh kategori aktif berdasarkan jenisnya.
     */
    private function activeCategoryCounts(User $user): array
    {
        $rows = DB::table('categories')
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->selectRaw('type, COUNT(*) AS total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $income = (int) ($rows['income'] ?? 0);
        $expense = (int) ($rows['expense'] ?? 0);

        return [
            'total' => $income + $expense,
            'income' => $income,
            'expense' => $expense,
        ];
    }

    /**
     * Mengambil anggaran kategori yang periode penuhnya berada
     * di dalam periode analisis.
     *
     * Anggaran overall tidak pernah diikutsertakan.
     */
    private function categoryBudgetTotals(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ) {
        return DB::table('budgets as b')
            ->join('categories as c', function ($join) {
                $join->on(
                    'c.id',
                    '=',
                    'b.category_id'
                )->on(
                    'c.user_id',
                    '=',
                    'b.user_id'
                );
            })
            ->leftJoin('transactions as t', function ($join) {
                $join->on('t.user_id', '=', 'b.user_id')
                    ->on('t.category_id', '=', 'b.category_id')
                    ->where('t.type', '=', 'expense')
                    ->whereColumn(
                        't.transaction_date',
                        '>=',
                        'b.period_start'
                    )
                    ->whereColumn(
                        't.transaction_date',
                        '<=',
                        'b.period_end'
                    );
            })
            ->where('b.user_id', $user->id)
            ->where('b.scope', 'category')
            ->where(
                'b.period_start',
                '>=',
                $from->toDateString()
            )
            ->where(
                'b.period_end',
                '<',
                $to->addDay()->toDateString()
            )
            ->groupBy(
                'b.id',
                'b.category_id',
                'b.amount_limit',
                'b.period_start',
                'b.period_end',
                'c.name',
                'c.icon',
                'c.is_active'
            )
            ->selectRaw(<<<'SQL'
                b.id AS budget_id,
                b.category_id,
                b.amount_limit,
                b.period_start,
                b.period_end,
                c.name AS category_name,
                c.icon AS category_icon,
                c.is_active AS category_is_active,
                COALESCE(
                    SUM(CAST(t.amount AS DECIMAL(20, 0))),
                    0
                ) AS spent_amount,
                COUNT(t.id) AS transaction_count
                SQL)
            ->orderBy('b.period_start')
            ->get();
    }

    /**
     * Menggabungkan pengeluaran kategori dengan anggaran kategori.
     */
    private function buildBudgetBreakdown(
        array $expenseCategories,
        $budgetRows,
        bool $hasCategoryBudgets,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $budgetsByCategory = [];

        foreach ($budgetRows as $budget) {
            $id = (int) $budget->category_id;

            if (! isset($budgetsByCategory[$id])) {
                $budgetsByCategory[$id] = [
                    'category_id' => $id,
                    'name' => $budget->category_name,
                    'icon' => $budget->category_icon,
                    'is_active' => (bool) $budget->category_is_active,
                    'amount_limit' => 0,
                    'period_spent_amount' => 0,
                    'periods' => [],
                ];
            }

            $budgetsByCategory[$id]['amount_limit'] +=
                (int) $budget->amount_limit;

            $budgetsByCategory[$id]['period_spent_amount'] +=
                (int) $budget->spent_amount;

            $budgetsByCategory[$id]['periods'][] = [
                'start_date' => substr((string) $budget->period_start, 0, 10),
                'end_date' => substr((string) $budget->period_end, 0, 10),
            ];
        }

        $expensesByCategory = [];

        foreach ($expenseCategories as $expense) {
            // Transaksi tanpa kategori tetap masuk ke expense breakdown,
            // tetapi tidak bisa dipetakan ke anggaran kategori.
            if ($expense['category_id'] === null) {
                continue;
            }

            $expensesByCategory[$expense['category_id']] = $expense;
        }

        $categoryIds = array_unique(array_merge(
            array_keys($expensesByCategory),
            array_keys($budgetsByCategory)
        ));

        $categories = [];

        foreach ($categoryIds as $id) {
            $expense = $expensesByCategory[$id] ?? null;
            $budget = $budgetsByCategory[$id] ?? null;

            $amount = (int) ($expense['amount'] ?? 0);

            $budgetLimit = $budget['amount_limit'] ?? null;

            $coverageComplete = $budget !== null
                && $this->coversWholePeriod(
                    $budget['periods'],
                    $from,
                    $to
                );

            $usagePercentage = (
                $coverageComplete
                && $budgetLimit > 0
            )
                ? round(($amount / $budgetLimit) * 100, 2)
                : null;

            if ($budget === null) {
                $budgetStatus = $hasCategoryBudgets
                    ? 'not_budgeted_for_period'
                    : 'no_category_budget';
            } elseif ($coverageComplete) {
                $budgetStatus = 'available';
            } else {
                $budgetStatus = 'partial_period_coverage';
            }

            $categories[] = [
                'category_id' => (int) $id,
                'name' => $expense['name'] ?? $budget['name'],
                'icon' => $expense['icon'] ?? $budget['icon'],
                'is_active' => (bool) (
                    $expense['is_active']
                    ?? $budget['is_active']
                ),
                'transaction_count' => (int) (
                    $expense['transaction_count']
                    ?? 0
                ),
                'expense_amount' => (string) $amount,
                'amount_limit' => $budgetLimit !== null
                    ? (string) $budgetLimit
                    : null,
                'usage_percentage' => $usagePercentage,
                'budget_status' => $budgetStatus,
                'budget_periods' => $budget['periods'] ?? [],
            ];
        }

        usort(
            $categories,
            fn ($a, $b) => (int) $b['expense_amount']
                <=> (int) $a['expense_amount']
        );

        $hasPeriodBudgets = $budgetRows->isNotEmpty();

        if (! $hasCategoryBudgets) {
            $emptyMessage = 'Belum ada anggaran kategori';
        } elseif (! $hasPeriodBudgets) {
            $emptyMessage = 'Belum ada anggaran kategori untuk periode ini';
        } else {
            $emptyMessage = null;
        }

        return [
            'has_category_budgets' => $hasCategoryBudgets,
            'has_period_category_budgets' => $hasPeriodBudgets,
            'empty_message' => $emptyMessage,
            'categories' => $categories,
        ];
    }

    /**
     * Memastikan rangkaian anggaran menutupi seluruh periode analisis
     * tanpa jeda atau periode yang tidak tercakup.
     */
    private function coversWholePeriod(
        array $periods,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): bool {
        if ($periods === []) {
            return false;
        }

        $cursor = $from->toDateString();

        foreach ($periods as $period) {
            if ($period['start_date'] > $cursor) {
                return false;
            }

            $nextDay = CarbonImmutable::parse(
                $period['end_date'],
                self::TZ
            )->addDay()->toDateString();

            if ($nextDay > $cursor) {
                $cursor = $nextDay;
            }

            if ($cursor > $to->toDateString()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Memilih kategori dengan penggunaan anggaran tertinggi
     * yang tidak melebihi 100%.
     */
    private function mostSuitableBudget(array $categories): ?array
    {
        $eligible = array_values(array_filter(
            $categories,
            fn ($category) => $category['budget_status'] === 'available'
                && $category['usage_percentage'] !== null
                && $category['usage_percentage'] <= 100
        ));

        if ($eligible === []) {
            return null;
        }

        usort(
            $eligible,
            fn ($a, $b) => $b['usage_percentage']
                <=> $a['usage_percentage']
        );

        $category = $eligible[0];

        return [
            'category_id' => $category['category_id'],
            'name' => $category['name'],
            'icon' => $category['icon'],
            'expense_amount' => $category['expense_amount'],
            'amount_limit' => $category['amount_limit'],
            'usage_percentage' => $category['usage_percentage'],
        ];
    }
}
