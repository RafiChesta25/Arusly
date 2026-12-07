<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetOverviewService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Satu payload untuk tab Ringkasan, Tren, dan Kategori.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user): array
    {
        $today = CarbonImmutable::now(self::TZ)->startOfDay();

        $budgets = $user->budgets()
            ->with('category:id,name,icon,is_active')
            ->orderBy('period_start')
            ->orderBy('period_end')
            ->orderBy('id')
            ->get();

        // Kelompok periode memakai pasangan tanggal yang sama persis.
        $groups = $budgets->groupBy(
            fn (Budget $budget) => $budget->period_start->toDateString()
                .'_'.$budget->period_end->toDateString()
        );

        $periodGroups = [];

        foreach ($groups as $periodKey => $groupBudgets) {
            $periodGroups[] = $this->buildGroup(
                $user,
                $periodKey,
                $groupBudgets,
                $today
            );
        }

        return [
            'today' => $today->toDateString(),
            'timezone' => self::TZ,
            'selected_period_key' => $this->selectDefaultGroup(
                $periodGroups,
                $today->toDateString()
            ),
            'period_groups' => $periodGroups,
            'fallback_distribution' => $this->fallbackDistribution($user, $today),
        ];
    }

    /**
     * @param  Collection<int, Budget>  $budgets
     * @return array<string, mixed>
     */
    private function buildGroup(
        User $user,
        string $periodKey,
        Collection $budgets,
        CarbonImmutable $today
    ): array {
        $overall = $budgets->firstWhere('scope', 'overall');
        $categoryBudgets = $budgets->where('scope', 'category')->values();

        $startDate = $budgets->first()->period_start->toDateString();
        $endDate = $budgets->first()->period_end->toDateString();
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $startDate, self::TZ);
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $endDate, self::TZ);

        $totalDays = (int) $start->diffInDays($end) + 1;

        if ($today->lt($start)) {
            $elapsedDays = 0;
        } elseif ($today->gt($end)) {
            $elapsedDays = $totalDays;
        } else {
            $elapsedDays = (int) $start->diffInDays($today) + 1;
        }

        $remainingDays = $totalDays - $elapsedDays;
        $timePercentage = $totalDays > 0
            ? round(($elapsedDays / $totalDays) * 100, 2)
            : 0.0;

        $hasOverall = $overall !== null;
        $categoryIds = $categoryBudgets
            ->pluck('category_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        // Untuk overall semua pengeluaran dihitung; untuk category-only
        // hanya transaksi kategori yang memiliki anggaran di kelompok ini.
        $rows = $this->expenseRows(
            $user,
            $startDate,
            $endDate,
            $hasOverall ? null : $categoryIds
        );

        $dailyTotals = [];
        $byCategory = [];
        $totalSpent = 0;
        $totalTransactions = 0;

        foreach ($rows as $row) {
            $amount = (int) $row->amount;
            $count = (int) $row->transaction_count;

            $totalSpent += $amount;
            $totalTransactions += $count;

            $dateKey = CarbonImmutable::parse(
                (string) $row->transaction_date,
                self::TZ
            )->toDateString();

            $dailyTotals[$dateKey] =
                ($dailyTotals[$dateKey] ?? 0) + $amount;

            $categoryKey = $row->category_id === null
                ? 'uncategorized'
                : (int) $row->category_id;

            if (! isset($byCategory[$categoryKey])) {
                $byCategory[$categoryKey] = [
                    'category_id' => $row->category_id === null
                        ? null
                        : (int) $row->category_id,
                    'name' => $row->category_id === null
                        ? 'Tanpa Kategori'
                        : $row->category_name,
                    'icon' => $row->category_id === null
                        ? 'ellipsis'
                        : $row->category_icon,
                    'amount' => 0,
                    'transaction_count' => 0,
                ];
            }

            $byCategory[$categoryKey]['amount'] += $amount;
            $byCategory[$categoryKey]['transaction_count'] += $count;
        }

        $totalBudget = $hasOverall
            ? (int) $overall->amount_limit
            : (int) $categoryBudgets->sum('amount_limit');

        $scopeUsed = $hasOverall
            ? 'overall'
            : ($categoryBudgets->isNotEmpty() ? 'category' : null);

        $remaining = $totalBudget - $totalSpent;

        $usagePercentage = $totalBudget > 0
            ? round(($totalSpent / $totalBudget) * 100, 2)
            : 0.0;

        $averageDaily = $elapsedDays > 0
            ? $totalSpent / $elapsedDays
            : 0.0;

        $projected = (int) round($averageDaily * $totalDays);

        $idealTotal = (int) round(
            $totalBudget * $elapsedDays / $totalDays
        );

        $variance = $totalSpent - $idealTotal;

        $categoryAllocation = (int) $categoryBudgets->sum('amount_limit');

        $categories = $this->categoryItems(
            $categoryBudgets,
            $byCategory,
            $elapsedDays,
            $totalDays,
            $timePercentage
        );

        $distribution = [
            'expense' => [
                'total' => (string) $totalSpent,
                'items' => $this->expenseDistribution(
                    $byCategory,
                    $totalSpent,
                    $hasOverall
                ),
            ],
            'allocation' => [
                'total' => (string) $categoryAllocation,
                'items' => $this->allocationDistribution(
                    $categoryBudgets,
                    $categoryAllocation
                ),
            ],
        ];

        return [
            'period_key' => $periodKey,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'total_days' => $totalDays,
                'elapsed_days' => $elapsedDays,
                'remaining_days' => $remainingDays,
                'time_percentage' => $timePercentage,
            ],
            'scope' => [
                'used' => $scopeUsed,
                'has_overall' => $hasOverall,
                'overall_budget_id' => $hasOverall ? (int) $overall->id : null,
                'overall_budget_name' => $hasOverall ? $overall->name : null,
                'category_budget_count' => $categoryBudgets->count(),
            ],
            'summary' => [
                'total_budget' => (string) $totalBudget,
                'total_spent' => (string) $totalSpent,
                'remaining' => (string) $remaining,
                'usage_percentage' => $usagePercentage,
                'transaction_count' => $totalTransactions,
                'reserve' => $this->reserve(
                    $hasOverall,
                    $hasOverall ? (int) $overall->amount_limit : null,
                    $categoryAllocation,
                    $categoryBudgets->isNotEmpty()
                ),
            ],
            'trend' => [
                'total_days' => $totalDays,
                'elapsed_days' => $elapsedDays,
                'remaining_days' => $remainingDays,
                'average_daily_expense' => (string) (int) round($averageDaily),
                'projected_expense' => (string) $projected,
                'actual_total_expense' => (string) $totalSpent,
                'ideal_total_expense' => (string) $idealTotal,
                'variance_amount' => (string) $variance,
                'series' => $this->trendSeries(
                    $start,
                    $end,
                    $dailyTotals,
                    $elapsedDays,
                    $totalDays,
                    $totalBudget
                ),
                'insights' => $this->insights(
                    $totalBudget,
                    $projected,
                    $totalSpent,
                    $idealTotal,
                    $elapsedDays,
                    $categories
                ),
            ],
            'categories' => [
                'total_allocation' => (string) $categoryAllocation,
                'total_spent' => (string) (int) $categoryBudgets
                    ->sum(fn (Budget $budget) => $byCategory[(int) $budget->category_id]['amount'] ?? 0),
                'items' => $categories,
            ],
            'distribution' => $distribution,
        ];
    }

    /**
     * Agregasi pengeluaran per tanggal dan kategori.
     *
     * @param  array<int, int>|null  $categoryIds  null berarti semua kategori (overall).
     * @return Collection<int, object>
     */
    private function expenseRows(
        User $user,
        string $from,
        string $to,
        ?array $categoryIds
    ) {
        return DB::table('transactions as t')
            ->leftJoin('categories as c', function ($join) {
                $join->on('c.id', '=', 't.category_id')
                    ->on('c.user_id', '=', 't.user_id');
            })
            ->where('t.user_id', $user->id)
            ->where('t.type', 'expense')
            ->where('t.transaction_date', '>=', $from)
            // SQLite menyimpan cast date dengan komponen waktu; pakai batas eksklusif.
            ->where(
                't.transaction_date',
                '<',
                CarbonImmutable::createFromFormat('!Y-m-d', $to, self::TZ)
                    ->addDay()
                    ->toDateString()
            )
            ->when(
                $categoryIds !== null,
                fn ($query) => $query->whereIn('t.category_id', $categoryIds)
            )
            ->groupBy(
                't.transaction_date',
                't.category_id',
                'c.name',
                'c.icon'
            )
            ->selectRaw(<<<'SQL'
                t.transaction_date,
                t.category_id,
                c.name AS category_name,
                c.icon AS category_icon,
                SUM(CAST(t.amount AS DECIMAL(20, 0))) AS amount,
                COUNT(t.id) AS transaction_count
                SQL)
            ->orderBy('t.transaction_date')
            ->get();
    }

    /**
     * @param  Collection<int, Budget>  $categoryBudgets
     * @param  array<string, array<string, mixed>>  $byCategory
     * @return array<int, array<string, mixed>>
     */
    private function categoryItems(
        Collection $categoryBudgets,
        array $byCategory,
        int $elapsedDays,
        int $totalDays,
        float $timePercentage
    ): array {
        $items = [];

        foreach ($categoryBudgets as $budget) {
            $spent = (int) ($byCategory[(int) $budget->category_id]['amount'] ?? 0);
            $count = (int) ($byCategory[(int) $budget->category_id]['transaction_count'] ?? 0);
            $limit = (int) $budget->amount_limit;

            $usagePercentage = $limit > 0
                ? round(($spent / $limit) * 100, 2)
                : 0.0;

            if ($usagePercentage > 100) {
                $status = 'over';
            } elseif ($elapsedDays > 0 && $usagePercentage > $timePercentage) {
                $status = 'warning';
            } else {
                $status = 'normal';
            }

            $averageDaily = $elapsedDays > 0
                ? $spent / $elapsedDays
                : 0.0;

            $idealAmount = (int) round(
                $limit * $elapsedDays / $totalDays
            );

            $items[] = [
                'budget_id' => (int) $budget->id,
                'budget_name' => $budget->name,
                'category_id' => (int) $budget->category_id,
                'name' => $budget->category?->name ?? $budget->name,
                'icon' => $budget->category?->icon ?? 'ellipsis',
                'notes' => $budget->notes,
                'amount_limit' => (string) $limit,
                'spent_amount' => (string) $spent,
                'remaining_amount' => (string) ($limit - $spent),
                'usage_percentage' => $usagePercentage,
                'transaction_count' => $count,
                'average_daily_expense' => (string) (int) round($averageDaily),
                'projected_expense' => (string) (int) round($averageDaily * $totalDays),
                'elapsed_days' => $elapsedDays,
                'ideal_amount' => (string) $idealAmount,
                'variance_amount' => (string) ($spent - $idealAmount),
                'status' => $status,
            ];
        }

        usort(
            $items,
            fn ($a, $b) => (int) $b['spent_amount'] <=> (int) $a['spent_amount']
        );

        return $items;
    }

    /**
     * @param  array<string, array<string, mixed>>  $byCategory
     * @return array<int, array<string, mixed>>
     */
    private function expenseDistribution(
        array $byCategory,
        int $total,
        bool $hasOverall
    ): array {
        $items = [];

        foreach ($byCategory as $row) {
            // Kelompok category-only tidak mencampur pengeluaran kategori
            // yang tidak memiliki anggaran pada kelompok tersebut.
            if (! $hasOverall && $row['category_id'] === null) {
                continue;
            }

            if ((int) $row['amount'] <= 0) {
                continue;
            }

            $items[] = [
                'category_id' => $row['category_id'],
                'name' => $row['name'],
                'icon' => $row['icon'],
                'amount' => (string) $row['amount'],
                'transaction_count' => (int) $row['transaction_count'],
                'percentage' => $total > 0
                    ? round(($row['amount'] / $total) * 100, 2)
                    : 0.0,
            ];
        }

        usort(
            $items,
            fn ($a, $b) => (int) $b['amount'] <=> (int) $a['amount']
        );

        return $items;
    }

    /**
     * @param  Collection<int, Budget>  $categoryBudgets
     * @return array<int, array<string, mixed>>
     */
    private function allocationDistribution(
        Collection $categoryBudgets,
        int $total
    ): array {
        $items = $categoryBudgets->map(fn (Budget $budget) => [
            'budget_id' => (int) $budget->id,
            'category_id' => (int) $budget->category_id,
            'name' => $budget->category?->name ?? $budget->name,
            'icon' => $budget->category?->icon ?? 'ellipsis',
            'amount_limit' => (string) (int) $budget->amount_limit,
            'percentage' => $total > 0
                ? round(((int) $budget->amount_limit / $total) * 100, 2)
                : 0.0,
        ])->all();

        usort(
            $items,
            fn ($a, $b) => (int) $b['amount_limit'] <=> (int) $a['amount_limit']
        );

        return $items;
    }

    /**
     * Cadangan hanya tersedia bila overall dan kategori berada pada
     * kelompok periode yang sama.
     *
     * @return array<string, mixed>
     */
    private function reserve(
        bool $hasOverall,
        ?int $overallLimit,
        int $categoryAllocation,
        bool $hasCategoryBudgets
    ): array {
        if (! $hasOverall || ! $hasCategoryBudgets) {
            return [
                'status' => 'unavailable',
                'amount' => null,
                'overall_limit' => $overallLimit === null ? null : (string) $overallLimit,
                'category_allocation' => (string) $categoryAllocation,
            ];
        }

        if ($categoryAllocation > $overallLimit) {
            return [
                'status' => 'exceeded',
                'amount' => '0',
                'overall_limit' => (string) $overallLimit,
                'category_allocation' => (string) $categoryAllocation,
            ];
        }

        $amount = $overallLimit - $categoryAllocation;

        return [
            'status' => $amount > 0 ? 'available' : 'none',
            'amount' => (string) $amount,
            'overall_limit' => (string) $overallLimit,
            'category_allocation' => (string) $categoryAllocation,
        ];
    }

    /**
     * Deret kumulatif aktual dan batas ideal per hari.
     *
     * @param  array<string, int>  $dailyTotals
     * @return array<string, array<int, mixed>>
     */
    private function trendSeries(
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $dailyTotals,
        int $elapsedDays,
        int $totalDays,
        int $totalBudget
    ): array {
        $labels = [];
        $actual = [];
        $ideal = [];
        $cumulative = 0;
        $day = 0;

        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $key = $date->toDateString();
            $labels[] = $key;
            $day++;

            if ($day <= $elapsedDays) {
                $cumulative += $dailyTotals[$key] ?? 0;
                $actual[] = $cumulative;
            } else {
                $actual[] = null;
            }

            $ideal[] = (int) round(
                $totalBudget * $day / max($totalDays, 1)
            );
        }

        return [
            'labels' => $labels,
            'actual' => $actual,
            'ideal' => $ideal,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<int, array{type: string, message: string}>
     */
    private function insights(
        int $totalBudget,
        int $projected,
        int $spent,
        int $idealTotal,
        int $elapsedDays,
        array $categories
    ): array {
        $insights = [];

        if ($elapsedDays === 0) {
            $insights[] = [
                'type' => 'info',
                'message' => 'Periode anggaran belum dimulai.',
            ];
        }

        if ($totalBudget > 0 && $projected > $totalBudget) {
            $insights[] = [
                'type' => 'warning',
                'message' => 'Proyeksi pengeluaran '.$this->rupiah($projected)
                    .' melebihi anggaran '.$this->rupiah($totalBudget).'.',
            ];
        }

        if ($elapsedDays > 0 && $spent > $idealTotal) {
            $insights[] = [
                'type' => 'warning',
                'message' => 'Pengeluaran berjalan lebih cepat dari alokasi waktu periode.',
            ];
        }

        $over = array_values(array_filter(
            $categories,
            fn ($category) => $category['status'] === 'over'
        ));

        if ($over !== []) {
            $insights[] = [
                'type' => 'warning',
                'message' => count($over).' kategori sudah melebihi batas anggaran.',
            ];
        }

        if ($insights === []) {
            $insights[] = [
                'type' => 'success',
                'message' => 'Pengeluaran masih dalam batas wajar.',
            ];
        }

        return $insights;
    }

    /**
     * Distribusi pengeluaran bulan berjalan saat pengguna belum punya
     * anggaran sama sekali.
     *
     * @return array<string, mixed>
     */
    private function fallbackDistribution(
        User $user,
        CarbonImmutable $today
    ): array {
        $from = $today->startOfMonth()->toDateString();
        $to = $today->endOfMonth()->toDateString();

        $rows = $this->expenseRows($user, $from, $to, null);

        $byCategory = [];
        $total = 0;

        foreach ($rows as $row) {
            $key = $row->category_id === null
                ? 'uncategorized'
                : (int) $row->category_id;

            if (! isset($byCategory[$key])) {
                $byCategory[$key] = [
                    'category_id' => $row->category_id === null
                        ? null
                        : (int) $row->category_id,
                    'name' => $row->category_id === null
                        ? 'Tanpa Kategori'
                        : $row->category_name,
                    'icon' => $row->category_id === null
                        ? 'ellipsis'
                        : $row->category_icon,
                    'amount' => 0,
                    'transaction_count' => 0,
                ];
            }

            $byCategory[$key]['amount'] += (int) $row->amount;
            $byCategory[$key]['transaction_count'] += (int) $row->transaction_count;
            $total += (int) $row->amount;
        }

        return [
            'period' => [
                'start_date' => $from,
                'end_date' => $to,
            ],
            'expense' => [
                'total' => (string) $total,
                'items' => $this->expenseDistribution($byCategory, $total, true),
            ],
        ];
    }

    /**
     * Kelompok default: overall yang mencakup hari ini, lalu kategori yang
     * mencakup hari ini. Bila masih seri, ambil periode berakhir paling akhir,
     * lalu mulai paling akhir, lalu period_key terkecil.
     *
     * @param  array<int, array<string, mixed>>  $groups
     */
    private function selectDefaultGroup(array $groups, string $today): ?string
    {
        if ($groups === []) {
            return null;
        }

        $containing = array_values(array_filter(
            $groups,
            fn ($group) => $group['period']['start_date'] <= $today
                && $group['period']['end_date'] >= $today
        ));

        $pool = $containing !== [] ? $containing : $groups;

        usort($pool, function ($a, $b) use ($containing) {
            if ($containing !== []) {
                $overallA = $a['scope']['has_overall'] ? 1 : 0;
                $overallB = $b['scope']['has_overall'] ? 1 : 0;

                if ($overallA !== $overallB) {
                    return $overallB <=> $overallA;
                }
            }

            return [
                $b['period']['end_date'],
                $b['period']['start_date'],
            ] <=> [
                $a['period']['end_date'],
                $a['period']['start_date'],
            ];
        });

        return $pool[0]['period_key'];
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
