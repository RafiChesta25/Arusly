<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BudgetUsageService
{
    /**
     * Menghitung pemakaian untuk sekumpulan anggaran sekaligus.
     *
     * Satu query agregasi digunakan untuk seluruh anggaran pada halaman
     * agar tidak terjadi N+1 query.
     *
     * @return array<int, array{
     *     spent_amount: string,
     *     remaining_amount: string,
     *     usage_percentage: float,
     *     transaction_count: int
     * }>
     */
    public function forBudgets(
        Collection $budgets,
        int $userId
    ): array {
        $budgetIds = $budgets->pluck('id')->all();

        if ($budgetIds === []) {
            return [];
        }

        $rows = DB::table('budgets as b')
            ->leftJoin('transactions as t', function ($join) {
                $join->on('t.user_id', '=', 'b.user_id')
                    ->where('t.type', '=', 'expense')
                    // Bandingkan tanggal saja: SQLite menyimpan cast date
                    // dengan komponen waktu, MySQL tidak. Keduanya didukung.
                    ->whereRaw(
                        'DATE(t.transaction_date) BETWEEN DATE(b.period_start) AND DATE(b.period_end)'
                    )
                    ->where(function ($query) {
                        $query->where('b.scope', '=', 'overall')
                            ->orWhereColumn(
                                't.category_id',
                                '=',
                                'b.category_id'
                            );
                    });
            })
            ->where('b.user_id', $userId)
            ->whereIn('b.id', $budgetIds)
            ->whereNull('b.deleted_at')
            ->groupBy('b.id', 'b.amount_limit')
            ->select([
                'b.id as budget_id',
                'b.amount_limit',
            ])
            ->selectRaw(<<<'SQL'
                COALESCE(
                    SUM(CAST(t.amount AS DECIMAL(20, 0))),
                    0
                ) AS spent_amount,
                COUNT(t.id) AS transaction_count
                SQL)
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $limit = (int) $row->amount_limit;
            $spent = (int) $row->spent_amount;

            $result[(int) $row->budget_id] = [
                'spent_amount' => (string) $spent,
                'remaining_amount' => (string) ($limit - $spent),
                'usage_percentage' => $limit > 0
                    ? round(($spent / $limit) * 100, 2)
                    : 0.0,
                'transaction_count' => (int) $row->transaction_count,
            ];
        }

        return $result;
    }
}
