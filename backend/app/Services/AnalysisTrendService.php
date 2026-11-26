<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class AnalysisTrendService
{
    private const TZ = 'Asia/Jakarta';

    /**
     * Menghasilkan data analisis tren untuk pengguna yang sedang login.
     *
     * @return array<string, mixed>
     */
    public function trends(User $user, array $filters = []): array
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

        $periodDays = (int) $from->diffInDays($to) + 1;

        $totals = $this->incomeExpenseTotals($user, $from, $to);

        $savingActivity = $this->savingActivity(
            $user,
            $from,
            $to
        );

        $savingBalance = $this->savingBalance(
            $user,
            $to
        );

        $averageDailyExpense = (int) round(
            $totals['expense'] / max($periodDays, 1)
        );

        return [
            'period' => [
                'start_date' => $from->toDateString(),
                'end_date' => $to->toDateString(),
                'days' => $periodDays,
            ],

            'metrics' => [
                'average_daily_expense' => [
                    'amount' => (string) $averageDailyExpense,
                    'total_expense' => (string) $totals['expense'],
                    'days' => $periodDays,
                ],

                'peak_expense' => $this->peakExpense(
                    $user,
                    $from,
                    $to
                ),

                'net_cash_flow' => [
                    'amount' => (string) (
                        $totals['income'] - $totals['expense']
                    ),
                    'income' => (string) $totals['income'],
                    'expense' => (string) $totals['expense'],
                ],

                'savings' => [
                    'period_deposits' => (string) $savingActivity['deposits'],
                    'period_withdrawals' => (string) $savingActivity['withdrawals'],
                    'period_net_change' => (string) (
                        $savingActivity['deposits']
                        - $savingActivity['withdrawals']
                    ),
                    'balance_as_of_end_date' => (string) $savingBalance,
                ],
            ],

            'cash_flow_trend' => $this->cashFlowTrend(
                $user,
                $from,
                $to,
                $periodDays
            ),

            'weekly_spending_pattern' => $this->weeklySpendingPattern(
                $user,
                $from,
                $to
            ),
        ];
    }

    /**
     * Menghitung pemasukan dan pengeluaran dalam periode.
     *
     * Transaksi tabungan tidak dimasukkan.
     *
     * @return array{income: int, expense: int}
     */
    private function incomeExpenseTotals(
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
     * Menghitung deposit dan withdrawal selama periode.
     *
     * @return array{deposits: int, withdrawals: int}
     */
    private function savingActivity(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'saving')
            ->where('transaction_date', '>=', $from->toDateString())
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->selectRaw(<<<'SQL'
                COALESCE(
                    SUM(
                        CASE WHEN saving_action = 'deposit'
                        THEN CAST(amount AS DECIMAL(20, 0))
                        ELSE 0 END
                    ), 0
                ) AS deposits,

                COALESCE(
                    SUM(
                        CASE WHEN saving_action = 'withdrawal'
                        THEN CAST(amount AS DECIMAL(20, 0))
                        ELSE 0 END
                    ), 0
                ) AS withdrawals
                SQL)
            ->first();

        return [
            'deposits' => (int) $row->deposits,
            'withdrawals' => (int) $row->withdrawals,
        ];
    }

    /**
     * Menghitung saldo tabungan kumulatif sampai tanggal akhir.
     *
     * Saldo ini tidak dibatasi tanggal awal periode.
     */
    private function savingBalance(
        User $user,
        CarbonImmutable $to
    ): int {
        $balance = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'saving')
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->selectRaw(<<<'SQL'
                COALESCE(
                    SUM(
                        CASE
                            WHEN saving_action = 'deposit'
                            THEN CAST(amount AS DECIMAL(20, 0))
                            WHEN saving_action = 'withdrawal'
                            THEN -CAST(amount AS DECIMAL(20, 0))
                            ELSE 0
                        END
                    ), 0
                ) AS balance
                SQL)
            ->value('balance');

        return (int) $balance;
    }

    /**
     * Mengambil satu transaksi pengeluaran dengan nominal terbesar.
     */
    private function peakExpense(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): ?array {
        // Left join keeps the peak expense visible if its category row is
        // gone; the category block is then returned as null.
        $transaction = DB::table('transactions')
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
            ->where('transactions.transaction_date', '>=', $from->toDateString())
            ->where('transactions.transaction_date', '<', $to->addDay()->toDateString())
            ->orderByDesc('transactions.amount')
            ->orderByDesc('transactions.transaction_date')
            ->orderByDesc('transactions.id')
            ->first([
                'transactions.id',
                'transactions.description',
                'transactions.transaction_date',
                'transactions.amount',
                'categories.id as category_id',
                'categories.name as category_name',
            ]);

        if ($transaction === null) {
            return null;
        }

        return [
            'transaction_id' => (int) $transaction->id,
            'date' => CarbonImmutable::parse(
                $transaction->transaction_date,
                self::TZ
            )->toDateString(),
            'description' => $transaction->description,
            'category' => $transaction->category_id === null ? null : [
                'id' => (int) $transaction->category_id,
                'name' => $transaction->category_name,
            ],
            'amount' => (string) $transaction->amount,
        ];
    }

    /**
     * Membuat seri pemasukan dan pengeluaran untuk grafik tren.
     *
     * Interval ditentukan dari panjang periode:
     * - Maksimal 45 hari: harian.
     * - Maksimal 180 hari: mingguan.
     * - Lebih dari 180 hari: bulanan.
     *
     * @return array<string, mixed>
     */
    private function cashFlowTrend(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to,
        int $periodDays
    ): array {
        $interval = match (true) {
            $periodDays <= 45 => 'day',
            $periodDays <= 180 => 'week',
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
            $key = match ($interval) {
                'day', 'week' => $cursor->toDateString(),
                default => $cursor->format('Y-m'),
            };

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
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->get([
                'type',
                'transaction_date',
                'amount',
            ]);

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
     * Menghitung rata-rata pengeluaran untuk setiap hari dalam seminggu.
     *
     * Hari tanpa transaksi tetap dihitung sebagai nol agar perbandingan
     * antarhari tidak bias oleh jumlah kemunculan hari dalam periode.
     *
     * @return array<string, mixed>
     */
    private function weeklySpendingPattern(
        User $user,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $dayNames = [
            1 => 'Senin',
            2 => 'Selasa',
            3 => 'Rabu',
            4 => 'Kamis',
            5 => 'Jumat',
            6 => 'Sabtu',
            7 => 'Minggu',
        ];

        $days = [];

        foreach ($dayNames as $number => $name) {
            $days[$number] = [
                'weekday_number' => $number,
                'weekday' => $name,
                'days_in_period' => 0,
                'transaction_count' => 0,
                'total_amount' => 0,
            ];
        }

        // Menghitung berapa kali setiap hari muncul dalam periode.
        for (
            $date = $from;
            $date->lessThanOrEqualTo($to);
            $date = $date->addDay()
        ) {
            $weekdayNumber = (int) $date->dayOfWeekIso;

            $days[$weekdayNumber]['days_in_period']++;
        }

        $transactions = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->where('transaction_date', '>=', $from->toDateString())
            ->where('transaction_date', '<', $to->addDay()->toDateString())
            ->get([
                'transaction_date',
                'amount',
            ]);

        foreach ($transactions as $transaction) {
            $date = CarbonImmutable::parse(
                $transaction->transaction_date,
                self::TZ
            );

            $weekdayNumber = (int) $date->dayOfWeekIso;

            $days[$weekdayNumber]['transaction_count']++;
            $days[$weekdayNumber]['total_amount'] +=
                (int) $transaction->amount;
        }

        $result = [];

        foreach ($days as $day) {
            $averageAmount = $day['days_in_period'] > 0
                ? (int) round(
                    $day['total_amount'] / $day['days_in_period']
                )
                : 0;

            $result[] = [
                'weekday_number' => $day['weekday_number'],
                'weekday' => $day['weekday'],
                'days_in_period' => $day['days_in_period'],
                'transaction_count' => $day['transaction_count'],
                'total_amount' => (string) $day['total_amount'],
                'average_amount' => (string) $averageAmount,
            ];
        }

        return [
            'metric' => 'average_daily_expense_by_weekday',
            'days' => $result,
        ];
    }
}
