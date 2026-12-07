<?php

namespace Tests\Feature\Reports;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportApiTest extends TestCase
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

    public function test_guest_cannot_access_report_endpoints(): void
    {
        foreach ([
            '/api/reports/summary',
            '/api/reports/trends',
            '/api/reports/expense-categories',
            '/api/reports/monthly',
            '/api/reports/categories',
            '/api/reports/yearly',
        ] as $uri) {
            $this->getJson($uri)->assertUnauthorized();
        }
    }

    public function test_summary_calculates_totals_count_and_cumulative_balance(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income', 'wallet');
        $food = $this->category($user, 'Makan', 'expense');
        $goal = $this->goal($user);

        // Sebelum periode: memengaruhi saldo akhir, bukan total periode.
        $this->transaction($user, 'income', $income, 100000, '2026-10-15');
        $this->transaction($user, 'expense', $food, 40000, '2026-10-15');
        $this->transaction(
            $user,
            'saving',
            null,
            10000,
            '2026-10-15',
            $goal,
            'deposit'
        );

        // Periode November.
        $this->transaction($user, 'income', $income, 500000, '2026-11-05');
        $this->transaction($user, 'expense', $food, 100000, '2026-11-05');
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

        $this->actingAs($user)
            ->getJson('/api/reports/summary')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period.start_date', '2026-11-01')
            ->assertJsonPath('data.period.end_date', '2026-11-25')
            ->assertJsonPath(
                'data.comparison_period.start_date',
                '2026-10-01'
            )
            ->assertJsonPath(
                'data.comparison_period.end_date',
                '2026-10-25'
            )
            ->assertJsonPath(
                'data.summary.total_income.amount',
                '500000'
            )
            ->assertJsonPath(
                'data.summary.total_income.previous_amount',
                '100000'
            )
            ->assertJsonPath(
                'data.summary.total_income.change_percent',
                400
            )
            ->assertJsonPath(
                'data.summary.total_expense.amount',
                '150000'
            )
            ->assertJsonPath(
                'data.summary.total_expense.change_percent',
                275
            )
            ->assertJsonPath(
                'data.summary.ending_balance.amount',
                '390000'
            )
            ->assertJsonPath(
                'data.summary.ending_balance.previous_amount',
                '50000'
            )
            ->assertJsonPath(
                'data.summary.ending_balance.change_percent',
                680
            )
            ->assertJsonPath(
                'data.summary.transaction_count.count',
                5
            )
            ->assertJsonPath(
                'data.summary.transaction_count.previous_count',
                3
            )
            ->assertJsonPath(
                'data.summary.transaction_count.change_percent',
                66.67
            );
    }

    public function test_full_calendar_month_compares_with_previous_month(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');

        $this->transaction($user, 'income', $income, 50000, '2026-09-10');
        $this->transaction($user, 'income', $income, 100000, '2026-10-10');

        $this->actingAs($user)
            ->getJson(
                '/api/reports/summary?start_date=2026-10-01&end_date=2026-10-31'
            )
            ->assertOk()
            ->assertJsonPath(
                'data.comparison_period.start_date',
                '2026-09-01'
            )
            ->assertJsonPath(
                'data.comparison_period.end_date',
                '2026-09-30'
            )
            ->assertJsonPath(
                'data.summary.total_income.amount',
                '100000'
            )
            ->assertJsonPath(
                'data.summary.total_income.previous_amount',
                '50000'
            );
    }

    public function test_custom_range_compares_with_same_number_of_days(): void
    {
        $this->freeze();

        $user = $this->user();

        $this->actingAs($user)
            ->getJson(
                '/api/reports/summary?start_date=2026-11-10&end_date=2026-11-20'
            )
            ->assertOk()
            ->assertJsonPath(
                'data.comparison_period.start_date',
                '2026-10-30'
            )
            ->assertJsonPath(
                'data.comparison_period.end_date',
                '2026-11-09'
            );
    }

    public function test_date_range_is_inclusive_on_both_ends(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');

        $this->transaction($user, 'expense', $food, 9000, '2026-11-09');
        $this->transaction($user, 'expense', $food, 10000, '2026-11-10');
        $this->transaction($user, 'expense', $food, 20000, '2026-11-20');
        $this->transaction($user, 'expense', $food, 30000, '2026-11-21');

        $this->actingAs($user)
            ->getJson(
                '/api/reports/summary?start_date=2026-11-10&end_date=2026-11-20'
            )
            ->assertOk()
            ->assertJsonPath(
                'data.summary.total_expense.amount',
                '30000'
            )
            ->assertJsonPath(
                'data.summary.transaction_count.count',
                2
            );
    }

    public function test_saving_transactions_affect_balance_but_not_income(): void
    {
        $this->freeze();

        $user = $this->user();
        $goal = $this->goal($user);

        $this->transaction(
            $user,
            'saving',
            null,
            30000,
            '2026-11-05',
            $goal,
            'deposit'
        );

        $this->transaction(
            $user,
            'saving',
            null,
            10000,
            '2026-11-06',
            $goal,
            'withdrawal'
        );

        $this->actingAs($user)
            ->getJson('/api/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.summary.total_income.amount', '0')
            ->assertJsonPath('data.summary.total_expense.amount', '0')
            ->assertJsonPath(
                'data.summary.transaction_count.count',
                2
            )
            ->assertJsonPath(
                'data.summary.ending_balance.amount',
                '-20000'
            );

        $this->getJson('/api/reports/trends')
            ->assertOk()
            ->assertJsonPath('data.series.0.income', '0')
            ->assertJsonPath('data.series.0.expense', '0');
    }

    public function test_saving_withdrawal_increases_balance_without_income(): void
    {
        $this->freeze();

        $user = $this->user();
        $goal = $this->goal($user);

        $this->transaction(
            $user,
            'saving',
            null,
            50000,
            '2026-11-07',
            $goal,
            'withdrawal'
        );

        $this->actingAs($user)
            ->getJson('/api/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.summary.total_income.amount', '0')
            ->assertJsonPath(
                'data.summary.ending_balance.amount',
                '50000'
            );
    }

    public function test_empty_period_returns_valid_zero_values(): void
    {
        $this->freeze();

        $user = $this->user();

        $this->actingAs($user)
            ->getJson(
                '/api/reports/summary?start_date=2026-10-01&end_date=2026-10-05'
            )
            ->assertOk()
            ->assertJsonPath('data.summary.total_income.amount', '0')
            ->assertJsonPath('data.summary.total_expense.amount', '0')
            ->assertJsonPath('data.summary.ending_balance.amount', '0')
            ->assertJsonPath('data.summary.transaction_count.count', 0)
            ->assertJsonPath(
                'data.summary.total_income.change_percent',
                null
            )
            ->assertJsonPath(
                'data.summary.total_expense.change_percent',
                null
            )
            ->assertJsonPath(
                'data.summary.ending_balance.change_percent',
                null
            )
            ->assertJsonPath(
                'data.summary.transaction_count.change_percent',
                null
            );

        $this->getJson('/api/reports/expense-categories')
            ->assertOk()
            ->assertJsonPath('data.total_amount', '0')
            ->assertJsonCount(0, 'data.categories');

        $this->getJson('/api/reports/categories')
            ->assertOk()
            ->assertJsonPath('data.totals.income', '0')
            ->assertJsonPath('data.totals.expense', '0')
            ->assertJsonCount(0, 'data.categories');
    }

    public function test_trends_fill_empty_dates_and_support_all_intervals(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $food = $this->category($user, 'Food', 'expense');
        $goal = $this->goal($user);

        $this->transaction($user, 'income', $income, 100, '2026-11-01');
        $this->transaction($user, 'expense', $food, 50, '2026-11-10');
        $this->transaction(
            $user,
            'saving',
            null,
            999,
            '2026-11-05',
            $goal,
            'deposit'
        );

        $daily = $this->actingAs($user)->getJson(
            '/api/reports/trends?start_date=2026-11-01&end_date=2026-11-10'
        )->assertOk()
            ->assertJsonPath('data.interval', 'day')
            ->assertJsonCount(10, 'data.series')
            ->assertJsonPath('data.series.0.period', '2026-11-01')
            ->assertJsonPath('data.series.0.income', '100')
            ->assertJsonPath('data.series.0.expense', '0')
            ->assertJsonPath('data.series.9.expense', '50')
            ->assertJsonPath('data.series.9.income', '0');

        $series = $daily->json('data.series');
        $this->assertSame(
            100,
            array_sum(array_map(fn ($row) => (int) $row['income'], $series))
        );
        $this->assertSame(
            50,
            array_sum(array_map(fn ($row) => (int) $row['expense'], $series))
        );

        $this->getJson(
            '/api/reports/trends?start_date=2026-09-22&end_date=2026-11-20'
        )->assertOk()->assertJsonPath('data.interval', 'week');

        $this->getJson(
            '/api/reports/trends?start_date=2026-05-05&end_date=2026-11-20'
        )->assertOk()->assertJsonPath('data.interval', 'month');
    }

    public function test_monthly_report_uses_cumulative_end_of_month_balance(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $food = $this->category($user, 'Food', 'expense');

        $this->transaction($user, 'income', $income, 100000, '2026-05-10');
        $this->transaction($user, 'expense', $food, 10000, '2026-06-05');
        $this->transaction($user, 'income', $income, 50000, '2026-10-10');
        $this->transaction($user, 'expense', $food, 20000, '2026-11-15');

        $this->actingAs($user)
            ->getJson('/api/reports/monthly')
            ->assertOk()
            ->assertJsonCount(6, 'data.months')
            ->assertJsonPath('data.months.0.period', '2026-11')
            ->assertJsonPath('data.months.0.income', '0')
            ->assertJsonPath('data.months.0.expense', '20000')
            ->assertJsonPath('data.months.0.balance', '120000')
            ->assertJsonPath('data.months.5.period', '2026-06')
            ->assertJsonPath('data.months.5.income', '0')
            ->assertJsonPath('data.months.5.expense', '10000')
            ->assertJsonPath('data.months.5.balance', '90000');
    }

    public function test_yearly_report_uses_cumulative_end_of_year_balance(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category($user, 'Gaji', 'income');
        $food = $this->category($user, 'Food', 'expense');

        $this->transaction($user, 'income', $income, 10000, '2021-12-31');
        $this->transaction($user, 'expense', $food, 1000, '2022-06-01');
        $this->transaction($user, 'income', $income, 5000, '2025-03-01');
        $this->transaction($user, 'expense', $food, 2000, '2026-11-15');

        $this->actingAs($user)
            ->getJson('/api/reports/yearly')
            ->assertOk()
            ->assertJsonCount(5, 'data.years')
            ->assertJsonPath('data.years.0.year', 2026)
            ->assertJsonPath('data.years.0.income', '0')
            ->assertJsonPath('data.years.0.expense', '2000')
            ->assertJsonPath('data.years.0.balance', '12000')
            ->assertJsonPath('data.years.4.year', 2022)
            ->assertJsonPath('data.years.4.income', '0')
            ->assertJsonPath('data.years.4.expense', '1000')
            ->assertJsonPath('data.years.4.balance', '9000');
    }

    public function test_category_reports_separate_types_and_include_uncategorized(): void
    {
        $this->freeze();

        $owner = $this->user();
        $other = $this->user('other@example.com');

        $salary = $this->category($owner, 'Gaji', 'income', 'wallet');
        $food = $this->category($owner, 'Makan', 'expense');
        $otherFood = $this->category($other, 'Rahasia', 'expense');

        $this->transaction($owner, 'income', $salary, 500000, '2026-11-05');
        $this->transaction($owner, 'expense', $food, 100000, '2026-11-05');
        $this->transaction($owner, 'expense', null, 50000, '2026-11-10');
        $this->transaction($other, 'expense', $otherFood, 900000, '2026-11-10');

        $response = $this->actingAs($owner)
            ->getJson('/api/reports/categories')
            ->assertOk()
            ->assertJsonPath('data.totals.income', '500000')
            ->assertJsonPath('data.totals.expense', '150000')
            ->assertJsonCount(3, 'data.categories')
            ->assertJsonPath('data.categories.0.type', 'expense')
            ->assertJsonPath('data.categories.0.name', 'Makan')
            ->assertJsonPath('data.categories.0.amount', '100000')
            ->assertJsonPath('data.categories.0.percentage', 66.67)
            ->assertJsonPath('data.categories.1.type', 'expense')
            ->assertJsonPath(
                'data.categories.1.name',
                'Tanpa Kategori'
            )
            ->assertJsonPath('data.categories.1.amount', '50000')
            ->assertJsonPath('data.categories.1.percentage', 33.33)
            ->assertJsonPath('data.categories.2.type', 'income')
            ->assertJsonPath('data.categories.2.name', 'Gaji')
            ->assertJsonPath('data.categories.2.amount', '500000')
            ->assertJsonPath('data.categories.2.percentage', 100);

        $this->assertStringNotContainsString(
            'Rahasia',
            $response->getContent()
        );

        $this->getJson('/api/reports/expense-categories')
            ->assertOk()
            ->assertJsonPath('data.total_amount', '150000')
            ->assertJsonCount(2, 'data.categories')
            ->assertJsonPath('data.categories.0.name', 'Makan')
            ->assertJsonPath('data.categories.0.percentage', 66.67)
            ->assertJsonPath(
                'data.categories.1.name',
                'Tanpa Kategori'
            )
            ->assertJsonPath('data.categories.1.percentage', 33.33);
    }

    public function test_reports_only_include_the_authenticated_users_data(): void
    {
        $this->freeze();

        $owner = $this->user();
        $other = $this->user('other@example.com');

        $ownerIncome = $this->category($owner, 'Owner Salary', 'income');
        $otherIncome = $this->category($other, 'Other Salary', 'income');

        $this->transaction(
            $owner,
            'income',
            $ownerIncome,
            100000,
            '2026-11-10'
        );
        $this->transaction(
            $other,
            'income',
            $otherIncome,
            900000,
            '2026-11-10'
        );

        foreach ([
            '/api/reports/summary',
            '/api/reports/trends',
            '/api/reports/monthly',
            '/api/reports/categories',
            '/api/reports/yearly',
        ] as $uri) {
            $response = $this->actingAs($owner)->getJson($uri);

            $response->assertOk();
            $this->assertStringNotContainsString(
                '900000',
                $response->getContent(),
                $uri
            );
        }

        $this->actingAs($owner)
            ->getJson('/api/reports/summary')
            ->assertOk()
            ->assertJsonPath(
                'data.summary.total_income.amount',
                '100000'
            );
    }

    public function test_report_date_filters_are_validated(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/reports/summary?start_date=2026-11-20&end_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->getJson('/api/reports/trends?start_date=2026-13-01&end_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->getJson('/api/reports/monthly?start_date=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->getJson('/api/reports/yearly?end_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');
    }
}
