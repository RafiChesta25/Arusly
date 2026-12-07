<?php

namespace Tests\Feature\Reports;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private function freeze(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-11-25 10:00', 'Asia/Jakarta')
        );
    }

    private function user(string $email = 'owner@example.com'): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function category(
        User $user,
        string $name,
        string $type,
        string $icon = 'utensils'
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => $icon,
            'is_active' => true,
        ]);
    }

    private function goal(User $user): SavingsGoal
    {
        return $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 1000000,
            'status' => 'active',
        ]);
    }

    private function transaction(
        User $user,
        string $type,
        ?Category $category,
        int $amount,
        string $date,
        ?SavingsGoal $goal = null,
        ?string $savingAction = null
    ): Transaction {
        return $user->transactions()->create([
            'category_id' => $type === 'saving' ? null : $category?->id,
            'savings_goal_id' => $type === 'saving' ? $goal?->id : null,
            'type' => $type,
            'saving_action' => $type === 'saving' ? $savingAction : null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => ucfirst($type),
            'notes' => null,
        ]);
    }

    /**
     * @param  array<string, string>  $query
     * @return array<string, mixed>
     */
    private function report(
        User $user,
        string $uri,
        array $query = []
    ): array {
        $url = $uri.($query === [] ? '' : '?'.http_build_query($query));

        return $this->actingAs($user)
            ->getJson($url)
            ->assertOk()
            ->json('data');
    }

    /**
     * @param  array<int, array<string, string>>  $series
     * @return array{income: int, expense: int}
     */
    private function seriesTotals(array $series): array
    {
        $totals = ['income' => 0, 'expense' => 0];

        foreach ($series as $bucket) {
            $totals['income'] += (int) $bucket['income'];
            $totals['expense'] += (int) $bucket['expense'];
        }

        return $totals;
    }

    /**
     * @return array{income: int, expense: int}
     */
    private function actualPeriodTotals(
        User $user,
        string $start,
        string $end
    ): array {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where('transaction_date', '>=', $start)
            ->where(
                'transaction_date',
                '<',
                CarbonImmutable::parse($end, 'Asia/Jakarta')
                    ->addDay()
                    ->toDateString()
            )
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(CASE WHEN type = 'income' THEN amount ELSE 0 END), 0) AS income,
                COALESCE(SUM(CASE WHEN type = 'expense' THEN amount ELSE 0 END), 0) AS expense
                SQL)
            ->first();

        return [
            'income' => (int) $row->income,
            'expense' => (int) $row->expense,
        ];
    }

    private function actualBalance(User $user, string $end): int
    {
        $row = DB::table('transactions')
            ->where('user_id', $user->id)
            ->where(
                'transaction_date',
                '<',
                CarbonImmutable::parse($end, 'Asia/Jakarta')
                    ->addDay()
                    ->toDateString()
            )
            ->selectRaw(<<<'SQL'
                COALESCE(SUM(
                    CASE
                        WHEN type = 'income' THEN amount
                        WHEN type = 'expense' THEN -amount
                        WHEN type = 'saving' AND saving_action = 'deposit' THEN -amount
                        WHEN type = 'saving' AND saving_action = 'withdrawal' THEN amount
                        ELSE 0
                    END
                ), 0) AS balance
                SQL)
            ->first();

        return (int) $row->balance;
    }

    /**
     * @return array{0: User, 1: Category, 2: Category, 3: SavingsGoal}
     */
    private function mixedLedger(): array
    {
        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income', 'wallet');
        $expense = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        $this->transaction($user, 'income', $income, 100000, '2026-10-05');
        $this->transaction($user, 'expense', $expense, 40000, '2026-10-10');
        $this->transaction($user, 'income', $income, 500000, '2026-11-03');
        $this->transaction($user, 'expense', $expense, 100000, '2026-11-04');
        $this->transaction($user, 'expense', null, 50000, '2026-11-10');
        $this->transaction(
            $user,
            'saving',
            null,
            30000,
            '2026-11-12',
            $goal,
            'deposit'
        );
        $this->transaction(
            $user,
            'saving',
            null,
            20000,
            '2026-11-20',
            $goal,
            'withdrawal'
        );

        return [$user, $income, $expense, $goal];
    }

    public function test_summary_matches_trends_for_the_same_period(): void
    {
        $this->freeze();
        [$user] = $this->mixedLedger();

        $query = [
            'start_date' => '2026-10-01',
            'end_date' => '2026-11-25',
        ];

        $summary = $this->report($user, '/api/reports/summary', $query);
        $trends = $this->report($user, '/api/reports/trends', $query);

        $this->assertSame(
            (int) $summary['summary']['total_income']['amount'],
            $this->seriesTotals($trends['series'])['income']
        );

        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            $this->seriesTotals($trends['series'])['expense']
        );

        $this->assertSame('600000', $summary['summary']['total_income']['amount']);
        $this->assertSame('190000', $summary['summary']['total_expense']['amount']);
    }

    public function test_expense_categories_match_summary_expense(): void
    {
        $this->freeze();
        [$user] = $this->mixedLedger();

        $query = [
            'start_date' => '2026-10-01',
            'end_date' => '2026-11-25',
        ];

        $summary = $this->report($user, '/api/reports/summary', $query);
        $report = $this->report(
            $user,
            '/api/reports/expense-categories',
            $query
        );

        $categoryTotal = array_sum(array_map(
            fn (array $category) => (int) $category['amount'],
            $report['categories']
        ));

        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            (int) $report['total_amount']
        );
        $this->assertSame((int) $report['total_amount'], $categoryTotal);

        $byName = collect($report['categories'])->keyBy('name');

        $this->assertSame('140000', $byName['Makan']['amount']);
        $this->assertSame(2, $byName['Makan']['transaction_count']);
        $this->assertSame('50000', $byName['Tanpa Kategori']['amount']);
        $this->assertEqualsWithDelta(
            100,
            array_sum(array_column($report['categories'], 'percentage')),
            0.01
        );
    }

    public function test_categories_match_summary_totals_per_type(): void
    {
        $this->freeze();
        [$user] = $this->mixedLedger();

        $query = [
            'start_date' => '2026-10-01',
            'end_date' => '2026-11-25',
        ];

        $summary = $this->report($user, '/api/reports/summary', $query);
        $report = $this->report($user, '/api/reports/categories', $query);

        $income = 0;
        $expense = 0;

        foreach ($report['categories'] as $category) {
            if ($category['type'] === 'income') {
                $income += (int) $category['amount'];
            } else {
                $expense += (int) $category['amount'];
            }
        }

        $this->assertSame(
            (int) $summary['summary']['total_income']['amount'],
            $income
        );
        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            $expense
        );
        $this->assertSame(
            (int) $report['totals']['income'],
            $income
        );
        $this->assertSame(
            (int) $report['totals']['expense'],
            $expense
        );
    }

    public function test_monthly_totals_are_cumulative_and_match_actual_transactions(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        // Saldo lama di luar jendela enam bulan.
        $this->transaction($user, 'income', $income, 1000000, '2026-05-10');

        $this->transaction($user, 'expense', $expense, 100000, '2026-06-05');
        $this->transaction($user, 'income', $income, 200000, '2026-07-15');
        $this->transaction(
            $user,
            'saving',
            null,
            50000,
            '2026-08-01',
            $goal,
            'deposit'
        );
        $this->transaction($user, 'expense', $expense, 30000, '2026-09-10');
        $this->transaction(
            $user,
            'saving',
            null,
            20000,
            '2026-10-20',
            $goal,
            'withdrawal'
        );
        $this->transaction($user, 'income', $income, 300000, '2026-11-15');
        $this->transaction($user, 'expense', $expense, 40000, '2026-11-25');

        // Di luar end_date, tidak boleh masuk bucket November.
        $this->transaction($user, 'expense', $expense, 999999, '2026-11-26');

        $monthly = $this->report($user, '/api/reports/monthly');

        $this->assertCount(6, $monthly['months']);
        $this->assertSame('2026-11', $monthly['months'][0]['period']);
        $this->assertSame('2026-06', $monthly['months'][5]['period']);

        $expected = [
            '2026-11' => ['income' => 300000, 'expense' => 40000, 'balance' => 1300000],
            '2026-10' => ['income' => 0, 'expense' => 0, 'balance' => 1040000],
            '2026-09' => ['income' => 0, 'expense' => 30000, 'balance' => 1020000],
            '2026-08' => ['income' => 0, 'expense' => 0, 'balance' => 1050000],
            '2026-07' => ['income' => 200000, 'expense' => 0, 'balance' => 1100000],
            '2026-06' => ['income' => 0, 'expense' => 100000, 'balance' => 900000],
        ];

        $sumIncome = 0;
        $sumExpense = 0;

        foreach ($monthly['months'] as $month) {
            $period = $month['period'];
            $bucketEnd = $period === '2026-11'
                ? '2026-11-25'
                : CarbonImmutable::parse($period.'-01')
                    ->endOfMonth()
                    ->toDateString();

            $actual = $this->actualPeriodTotals(
                $user,
                $period.'-01',
                $bucketEnd
            );

            $this->assertSame(
                (string) $expected[$period]['income'],
                $month['income'],
                $period.' income'
            );
            $this->assertSame(
                (string) $expected[$period]['expense'],
                $month['expense'],
                $period.' expense'
            );
            $this->assertSame(
                (string) $expected[$period]['balance'],
                $month['balance'],
                $period.' balance'
            );

            // Angka bulanan harus sama dengan agregasi transaksi langsung.
            $this->assertSame($actual['income'], (int) $month['income']);
            $this->assertSame($actual['expense'], (int) $month['expense']);
            $this->assertSame(
                $this->actualBalance($user, $bucketEnd),
                (int) $month['balance']
            );

            $sumIncome += (int) $month['income'];
            $sumExpense += (int) $month['expense'];
        }

        // Enam bucket adalah partisi [2026-06-01, 2026-11-25].
        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-06-01',
            'end_date' => '2026-11-25',
        ]);

        $this->assertSame(
            (int) $summary['summary']['total_income']['amount'],
            $sumIncome
        );
        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            $sumExpense
        );
        $this->assertSame(
            $this->actualBalance($user, '2026-11-25'),
            (int) $summary['summary']['ending_balance']['amount']
        );
    }

    public function test_yearly_totals_are_cumulative_and_match_actual_transactions(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        // Saldo dari tahun sebelum jendela lima tahun.
        $this->transaction($user, 'income', $income, 10000, '2021-12-31');

        $this->transaction($user, 'expense', $expense, 1000, '2022-06-01');
        $this->transaction($user, 'income', $income, 2000, '2023-03-01');
        $this->transaction(
            $user,
            'saving',
            null,
            500,
            '2024-04-01',
            $goal,
            'deposit'
        );
        $this->transaction(
            $user,
            'saving',
            null,
            300,
            '2025-05-01',
            $goal,
            'withdrawal'
        );
        $this->transaction($user, 'expense', $expense, 2000, '2026-06-01');
        $this->transaction($user, 'income', $income, 1000, '2026-11-25');

        // Di luar end_date, tidak boleh masuk bucket 2026.
        $this->transaction($user, 'expense', $expense, 999999, '2026-12-31');

        $yearly = $this->report($user, '/api/reports/yearly');

        $this->assertCount(5, $yearly['years']);
        $this->assertSame(2026, $yearly['years'][0]['year']);
        $this->assertSame(2022, $yearly['years'][4]['year']);

        $expected = [
            2026 => ['income' => 1000, 'expense' => 2000, 'balance' => 9800],
            2025 => ['income' => 0, 'expense' => 0, 'balance' => 10800],
            2024 => ['income' => 0, 'expense' => 0, 'balance' => 10500],
            2023 => ['income' => 2000, 'expense' => 0, 'balance' => 11000],
            2022 => ['income' => 0, 'expense' => 1000, 'balance' => 9000],
        ];

        $sumIncome = 0;
        $sumExpense = 0;

        foreach ($yearly['years'] as $year) {
            $period = (int) $year['year'];
            $bucketEnd = $period === 2026
                ? '2026-11-25'
                : $period.'-12-31';

            $actual = $this->actualPeriodTotals(
                $user,
                $period.'-01-01',
                $bucketEnd
            );

            $this->assertSame(
                (string) $expected[$period]['income'],
                $year['income'],
                $period.' income'
            );
            $this->assertSame(
                (string) $expected[$period]['expense'],
                $year['expense'],
                $period.' expense'
            );
            $this->assertSame(
                (string) $expected[$period]['balance'],
                $year['balance'],
                $period.' balance'
            );
            $this->assertSame($actual['income'], (int) $year['income']);
            $this->assertSame($actual['expense'], (int) $year['expense']);
            $this->assertSame(
                $this->actualBalance($user, $bucketEnd),
                (int) $year['balance']
            );

            $sumIncome += (int) $year['income'];
            $sumExpense += (int) $year['expense'];
        }

        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2022-01-01',
            'end_date' => '2026-11-25',
        ]);

        $this->assertSame(
            (int) $summary['summary']['total_income']['amount'],
            $sumIncome
        );
        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            $sumExpense
        );
        $this->assertSame(
            $this->actualBalance($user, '2026-11-25'),
            (int) $summary['summary']['ending_balance']['amount']
        );
    }

    public function test_empty_period_keeps_the_cumulative_balance(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        $this->transaction($user, 'income', $income, 100000, '2026-10-15');
        $this->transaction($user, 'expense', $expense, 40000, '2026-10-15');
        $this->transaction(
            $user,
            'saving',
            null,
            10000,
            '2026-10-15',
            $goal,
            'deposit'
        );

        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-10',
        ]);

        $this->assertSame('0', $summary['summary']['total_income']['amount']);
        $this->assertSame('0', $summary['summary']['total_expense']['amount']);
        $this->assertSame(0, $summary['summary']['transaction_count']['count']);
        $this->assertSame(
            '50000',
            $summary['summary']['ending_balance']['amount']
        );
        $this->assertSame(
            50000,
            $this->actualBalance($user, '2026-11-10')
        );

        $monthly = $this->report($user, '/api/reports/monthly');

        $october = collect($monthly['months'])->firstWhere('period', '2026-10');

        $this->assertSame('100000', $october['income']);
        $this->assertSame('40000', $october['expense']);
        $this->assertSame('50000', $october['balance']);
    }

    public function test_period_boundaries_are_inclusive_and_prior_transactions_count_for_balance(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');

        $this->transaction($user, 'income', $income, 100000, '2026-10-01');
        $this->transaction($user, 'expense', $expense, 7000, '2026-11-09');
        $this->transaction($user, 'income', $income, 10000, '2026-11-10');
        $this->transaction($user, 'expense', $expense, 5000, '2026-11-20');
        $this->transaction($user, 'income', $income, 9000, '2026-11-21');

        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-11-10',
            'end_date' => '2026-11-20',
        ]);

        $this->assertSame('10000', $summary['summary']['total_income']['amount']);
        $this->assertSame('5000', $summary['summary']['total_expense']['amount']);
        $this->assertSame(2, $summary['summary']['transaction_count']['count']);
        $this->assertSame('98000', $summary['summary']['ending_balance']['amount']);
        $this->assertSame(98000, $this->actualBalance($user, '2026-11-20'));
    }

    public function test_negative_previous_balance_keeps_change_percent_null(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');

        $this->transaction($user, 'income', $income, 10000, '2026-10-05');
        $this->transaction($user, 'expense', $expense, 60000, '2026-10-06');
        $this->transaction($user, 'income', $income, 30000, '2026-11-05');

        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $this->assertSame('-20000', $summary['summary']['ending_balance']['amount']);
        $this->assertSame(
            '-50000',
            $summary['summary']['ending_balance']['previous_amount']
        );
        $this->assertSame(
            '30000',
            $summary['summary']['ending_balance']['change_amount']
        );
        $this->assertNull(
            $summary['summary']['ending_balance']['change_percent']
        );
        $this->assertSame(
            'increased',
            $summary['summary']['ending_balance']['trend']
        );

        $october = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
        ]);

        $this->assertSame('-50000', $october['summary']['ending_balance']['amount']);
        $this->assertNull(
            $october['summary']['ending_balance']['change_percent']
        );
        $this->assertSame(
            'decreased',
            $october['summary']['ending_balance']['trend']
        );
    }

    public function test_zero_current_period_reports_full_decrease(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');

        $this->transaction($user, 'income', $income, 50000, '2026-10-10');

        $summary = $this->report($user, '/api/reports/summary', [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ]);

        $this->assertSame('0', $summary['summary']['total_income']['amount']);
        $this->assertSame(
            '50000',
            $summary['summary']['total_income']['previous_amount']
        );
        $this->assertSame(
            '-50000',
            $summary['summary']['total_income']['change_amount']
        );
        $this->assertSame(
            -100,
            $summary['summary']['total_income']['change_percent']
        );
        $this->assertSame(
            'decreased',
            $summary['summary']['total_income']['trend']
        );
    }

    public function test_trend_interval_boundaries(): void
    {
        $this->freeze();

        $user = $this->user();

        $cases = [
            ['2026-01-01', '2026-01-07', 'day'],
            ['2026-01-01', '2026-01-14', 'day'],
            ['2026-01-01', '2026-01-15', 'week'],
            ['2026-01-01', '2026-03-31', 'week'],
            ['2026-01-01', '2026-04-01', 'month'],
            ['2026-12-01', '2026-12-31', 'week'],
            ['2026-01-01', '2026-12-31', 'month'],
        ];

        foreach ($cases as [$start, $end, $interval]) {
            $report = $this->report($user, '/api/reports/trends', [
                'start_date' => $start,
                'end_date' => $end,
            ]);

            $this->assertSame(
                $interval,
                $report['interval'],
                $start.'..'.$end
            );
        }

        $daily = $this->report($user, '/api/reports/trends', [
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-07',
        ]);

        $this->assertCount(7, $daily['series']);
        $this->assertSame('2026-01-01', $daily['series'][0]['period']);
        $this->assertSame('2026-01-07', $daily['series'][6]['period']);

        $fullMonth = $this->report($user, '/api/reports/trends', [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
        ]);

        $this->assertCount(5, $fullMonth['series']);
    }

    public function test_weekly_buckets_start_on_monday_and_sum_to_summary(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');

        $this->transaction($user, 'income', $income, 100, '2026-01-01');
        $this->transaction($user, 'expense', $expense, 40, '2026-01-04');
        $this->transaction($user, 'income', $income, 200, '2026-01-05');
        $this->transaction($user, 'expense', $expense, 60, '2026-02-15');

        $query = [
            'start_date' => '2026-01-01',
            'end_date' => '2026-02-15',
        ];

        $trends = $this->report($user, '/api/reports/trends', $query);
        $summary = $this->report($user, '/api/reports/summary', $query);

        $this->assertSame('week', $trends['interval']);

        $previous = null;

        foreach ($trends['series'] as $bucket) {
            $period = CarbonImmutable::parse($bucket['period'], 'Asia/Jakarta');

            $this->assertTrue(
                $period->isMonday(),
                $bucket['period'].' harus Senin'
            );

            if ($previous !== null) {
                $this->assertSame(
                    $previous->addWeek()->toDateString(),
                    $period->toDateString(),
                    'bucket mingguan harus berurutan tanpa celah'
                );
            }

            $previous = $period;
        }

        $byPeriod = collect($trends['series'])->keyBy('period');

        $this->assertSame('100', $byPeriod['2025-12-29']['income']);
        $this->assertSame('40', $byPeriod['2025-12-29']['expense']);
        $this->assertSame('200', $byPeriod['2026-01-05']['income']);
        $this->assertSame('60', $byPeriod['2026-02-09']['expense']);

        $totals = $this->seriesTotals($trends['series']);

        $this->assertSame(
            (int) $summary['summary']['total_income']['amount'],
            $totals['income']
        );
        $this->assertSame(
            (int) $summary['summary']['total_expense']['amount'],
            $totals['expense']
        );
    }

    public function test_daily_and_monthly_buckets_have_no_gaps(): void
    {
        $this->freeze();

        $user = $this->user();
        $expense = $this->category($user, 'Makan', 'expense');

        $this->transaction($user, 'expense', $expense, 1000, '2026-01-05');

        $daily = $this->report($user, '/api/reports/trends', [
            'start_date' => '2026-01-03',
            'end_date' => '2026-01-07',
        ]);

        $this->assertSame(
            ['2026-01-03', '2026-01-04', '2026-01-05', '2026-01-06', '2026-01-07'],
            array_column($daily['series'], 'period')
        );
        $this->assertSame('0', $daily['series'][0]['income']);
        $this->assertSame('0', $daily['series'][0]['expense']);
        $this->assertSame('1000', $daily['series'][2]['expense']);

        $monthly = $this->report($user, '/api/reports/trends', [
            'start_date' => '2026-01-15',
            'end_date' => '2026-07-20',
        ]);

        $this->assertSame('month', $monthly['interval']);
        $this->assertSame(
            ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07'],
            array_column($monthly['series'], 'period')
        );
    }

    public function test_large_amounts_keep_precision(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        $this->transaction(
            $user,
            'income',
            $income,
            1000000000000,
            '2026-11-05'
        );
        $this->transaction(
            $user,
            'expense',
            $expense,
            999999999999,
            '2026-11-06'
        );
        $this->transaction(
            $user,
            'saving',
            null,
            1000000000000,
            '2026-11-07',
            $goal,
            'withdrawal'
        );

        $summary = $this->report($user, '/api/reports/summary');

        $this->assertSame(
            '1000000000000',
            $summary['summary']['total_income']['amount']
        );
        $this->assertSame(
            '999999999999',
            $summary['summary']['total_expense']['amount']
        );
        $this->assertSame(
            '1000000000001',
            $summary['summary']['ending_balance']['amount']
        );

        $monthly = $this->report($user, '/api/reports/monthly');
        $this->assertSame('1000000000000', $monthly['months'][0]['income']);
        $this->assertSame('999999999999', $monthly['months'][0]['expense']);
        $this->assertSame('1000000000001', $monthly['months'][0]['balance']);

        $yearly = $this->report($user, '/api/reports/yearly');
        $this->assertSame('1000000000000', $yearly['years'][0]['income']);
        $this->assertSame('999999999999', $yearly['years'][0]['expense']);
        $this->assertSame('1000000000001', $yearly['years'][0]['balance']);

        $categories = $this->report($user, '/api/reports/expense-categories');
        $this->assertSame('999999999999', $categories['total_amount']);
    }

    public function test_requests_cannot_select_another_users_data(): void
    {
        $this->freeze();

        $owner = $this->user();
        $other = $this->user('other@example.com');

        $ownerIncome = $this->category($owner, 'Owner', 'income');
        $otherIncome = $this->category($other, 'Other', 'income');

        $this->transaction($owner, 'income', $ownerIncome, 100000, '2026-11-10');
        $this->transaction($other, 'income', $otherIncome, 900000, '2026-11-10');

        $summary = $this->report($owner, '/api/reports/summary', [
            'user_id' => (string) $other->id,
        ]);

        $this->assertSame('100000', $summary['summary']['total_income']['amount']);

        $monthly = $this->report($owner, '/api/reports/monthly', [
            'user_id' => (string) $other->id,
        ]);

        $this->assertSame('100000', $monthly['months'][0]['income']);
    }

    public function test_all_report_endpoints_are_private_and_uncached(): void
    {
        $this->freeze();

        $user = $this->user();

        foreach ([
            '/api/reports/summary',
            '/api/reports/trends',
            '/api/reports/expense-categories',
            '/api/reports/monthly',
            '/api/reports/categories',
            '/api/reports/yearly',
        ] as $uri) {
            $this->actingAs($user)
                ->getJson($uri)
                ->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private');
        }
    }

    public function test_monthly_and_yearly_query_counts_do_not_grow_with_rows(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $expense = $this->category($user, 'Makan', 'expense');

        for ($i = 0; $i < 50; $i++) {
            $this->transaction(
                $user,
                'income',
                $income,
                1000,
                '2026-'.str_pad((string) (($i % 11) + 1), 2, '0', STR_PAD_LEFT).'-10'
            );
            $this->transaction(
                $user,
                'expense',
                $expense,
                500,
                '2026-'.str_pad((string) (($i % 11) + 1), 2, '0', STR_PAD_LEFT).'-11'
            );
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/reports/monthly')->assertOk();
        $monthlyQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->getJson('/api/reports/yearly')->assertOk();
        $yearlyQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // 6/5 bucket kumulatif + 1 query awal, bukan satu query per transaksi.
        $this->assertLessThanOrEqual(8, $monthlyQueries);
        $this->assertLessThanOrEqual(7, $yearlyQueries);
    }
}
