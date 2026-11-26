<?php

namespace Tests\Feature\Analysis;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalysisTrendApiTest extends TestCase
{
    use RefreshDatabase;

    private function freeze(): void
    {
        $this->travelTo(
            CarbonImmutable::parse(
                '2026-11-25 10:00',
                'Asia/Jakarta'
            )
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
        bool $active = true
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => 'tag',
            'is_active' => $active,
        ]);
    }

    private function goal(User $user, string $name = 'Laptop'): SavingsGoal
    {
        return $user->savingsGoals()->create([
            'name' => $name,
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
        array $extra = []
    ): Transaction {
        $isSaving = $type === 'saving';

        return $user->transactions()->create([
            'category_id' => $isSaving ? null : $category->id,
            'savings_goal_id' => $isSaving
                ? $extra['savings_goal_id']
                : null,
            'type' => $type,
            'saving_action' => $isSaving
                ? $extra['saving_action']
                : null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => $extra['description'] ?? ucfirst($type),
            'notes' => null,
        ]);
    }

    public function test_guest_cannot_access_analysis_trends(): void
    {
        $this->getJson('/api/analysis/trends')
            ->assertUnauthorized();
    }

    public function test_trends_calculates_all_metrics_for_the_authenticated_user(): void
    {
        $this->freeze();

        $user = $this->user();
        $goal = $this->goal($user);

        $income = $this->category($user, 'Gaji', 'income');
        $food = $this->category($user, 'Makan', 'expense');
        $fun = $this->category($user, 'Hiburan', 'expense');

        $this->transaction($user, 'income', $income, 500000, '2026-11-05');
        $this->transaction($user, 'expense', $food, 100000, '2026-11-05');
        $this->transaction($user, 'expense', $fun, 50000, '2026-11-10');

        // Saving activity inside the period.
        $this->transaction($user, 'saving', null, 200000, '2026-11-03', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);
        $this->transaction($user, 'saving', null, 50000, '2026-11-12', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'withdrawal',
        ]);

        // Saving history before the period still counts toward the balance.
        $this->transaction($user, 'saving', null, 100000, '2026-10-15', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        // Everything after the end date must be ignored.
        $this->transaction($user, 'expense', $food, 700000, '2026-11-26');
        $this->transaction($user, 'saving', null, 999999, '2026-11-26', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        $this->actingAs($user)
            ->getJson('/api/analysis/trends')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period.start_date', '2026-11-01')
            ->assertJsonPath('data.period.end_date', '2026-11-25')
            ->assertJsonPath('data.period.days', 25)
            // 150.000 expense over 25 calendar days.
            ->assertJsonPath('data.metrics.average_daily_expense.amount', '6000')
            ->assertJsonPath('data.metrics.average_daily_expense.total_expense', '150000')
            ->assertJsonPath('data.metrics.average_daily_expense.days', 25)
            ->assertJsonPath('data.metrics.peak_expense.amount', '100000')
            ->assertJsonPath('data.metrics.peak_expense.date', '2026-11-05')
            ->assertJsonPath('data.metrics.peak_expense.category.name', 'Makan')
            ->assertJsonPath('data.metrics.net_cash_flow.amount', '350000')
            ->assertJsonPath('data.metrics.net_cash_flow.income', '500000')
            ->assertJsonPath('data.metrics.net_cash_flow.expense', '150000')
            ->assertJsonPath('data.metrics.savings.period_deposits', '200000')
            ->assertJsonPath('data.metrics.savings.period_withdrawals', '50000')
            ->assertJsonPath('data.metrics.savings.period_net_change', '150000')
            ->assertJsonPath('data.metrics.savings.balance_as_of_end_date', '250000')
            ->assertJsonPath('data.cash_flow_trend.interval', 'day')
            ->assertJsonCount(25, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.4.period', '2026-11-05')
            ->assertJsonPath('data.cash_flow_trend.series.4.income', '500000')
            ->assertJsonPath('data.cash_flow_trend.series.4.expense', '100000')
            ->assertJsonPath('data.cash_flow_trend.series.9.period', '2026-11-10')
            ->assertJsonPath('data.cash_flow_trend.series.9.expense', '50000')
            ->assertJsonCount(7, 'data.weekly_spending_pattern.days');
    }

    public function test_trends_only_uses_the_authenticated_users_data(): void
    {
        $this->freeze();

        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $ownerCategory = $this->category($owner, 'Owner Food', 'expense');
        $otherCategory = $this->category($other, 'Other Food', 'expense');
        $otherGoal = $this->goal($other, 'Other Goal');

        $this->transaction($owner, 'expense', $ownerCategory, 100000, '2026-11-10');

        $this->transaction($other, 'income', $this->category($other, 'Other Salary', 'income'), 5000000, '2026-11-10');
        $this->transaction($other, 'expense', $otherCategory, 900000, '2026-11-10');
        $this->transaction($other, 'saving', null, 300000, '2026-11-10', [
            'savings_goal_id' => $otherGoal->id,
            'saving_action' => 'deposit',
        ]);

        $response = $this->actingAs($owner)
            // user_id from the request must never override the session user.
            ->getJson('/api/analysis/trends?user_id=' . $other->id);

        $response->assertOk()
            ->assertJsonPath('data.metrics.average_daily_expense.total_expense', '100000')
            ->assertJsonPath('data.metrics.net_cash_flow.income', '0')
            ->assertJsonPath('data.metrics.net_cash_flow.amount', '-100000')
            ->assertJsonPath('data.metrics.peak_expense.amount', '100000')
            ->assertJsonPath('data.metrics.savings.period_deposits', '0')
            ->assertJsonPath('data.metrics.savings.balance_as_of_end_date', '0');

        $this->assertStringNotContainsString(
            'Other Food',
            $response->getContent()
        );
    }

    public function test_saving_transactions_are_excluded_from_income_and_expense(): void
    {
        $this->freeze();

        $user = $this->user();
        $goal = $this->goal($user);

        $this->transaction($user, 'saving', null, 250000, '2026-11-10', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        $this->actingAs($user)
            ->getJson('/api/analysis/trends')
            ->assertOk()
            ->assertJsonPath('data.metrics.net_cash_flow.income', '0')
            ->assertJsonPath('data.metrics.net_cash_flow.expense', '0')
            ->assertJsonPath('data.metrics.net_cash_flow.amount', '0')
            ->assertJsonPath('data.metrics.average_daily_expense.amount', '0')
            ->assertJsonPath('data.metrics.peak_expense', null)
            ->assertJsonPath('data.metrics.savings.period_deposits', '250000')
            ->assertJsonPath('data.metrics.savings.balance_as_of_end_date', '250000')
            ->assertJsonPath('data.cash_flow_trend.series.9.income', '0')
            ->assertJsonPath('data.cash_flow_trend.series.9.expense', '0');
    }

    public function test_saving_balance_includes_transactions_before_the_period(): void
    {
        $this->freeze();

        $user = $this->user();
        $goal = $this->goal($user);

        $this->transaction($user, 'saving', null, 100000, '2026-11-01', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);
        $this->transaction($user, 'saving', null, 50000, '2026-11-15', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);
        // The end date itself must still count.
        $this->transaction($user, 'saving', null, 40000, '2026-11-20', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);
        $this->transaction($user, 'saving', null, 30000, '2026-10-20', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'withdrawal',
        ]);

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-10&end_date=2026-11-20')
            ->assertOk()
            ->assertJsonPath('data.metrics.savings.period_deposits', '90000')
            ->assertJsonPath('data.metrics.savings.period_withdrawals', '0')
            ->assertJsonPath('data.metrics.savings.balance_as_of_end_date', '160000');
    }

    public function test_period_boundaries_are_inclusive(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');

        $this->transaction($user, 'expense', $food, 9000, '2026-11-09');
        $this->transaction($user, 'expense', $food, 10000, '2026-11-10');
        $this->transaction($user, 'expense', $food, 20000, '2026-11-20');
        $this->transaction($user, 'expense', $food, 30000, '2026-11-21');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-10&end_date=2026-11-20')
            ->assertOk()
            ->assertJsonPath('data.period.start_date', '2026-11-10')
            ->assertJsonPath('data.period.end_date', '2026-11-20')
            ->assertJsonPath('data.period.days', 11)
            ->assertJsonPath('data.metrics.average_daily_expense.total_expense', '30000')
            ->assertJsonPath('data.metrics.peak_expense.amount', '20000')
            ->assertJsonCount(11, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.0.period', '2026-11-10')
            ->assertJsonPath('data.cash_flow_trend.series.0.expense', '10000')
            ->assertJsonPath('data.cash_flow_trend.series.10.period', '2026-11-20')
            ->assertJsonPath('data.cash_flow_trend.series.10.expense', '20000');
    }

    public function test_empty_period_returns_zero_metrics_and_a_valid_series(): void
    {
        $this->freeze();

        $user = $this->user();

        $response = $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-10&end_date=2026-11-20');

        $response->assertOk()
            ->assertJsonPath('data.metrics.average_daily_expense.amount', '0')
            ->assertJsonPath('data.metrics.average_daily_expense.total_expense', '0')
            ->assertJsonPath('data.metrics.peak_expense', null)
            ->assertJsonPath('data.metrics.net_cash_flow.amount', '0')
            ->assertJsonPath('data.metrics.savings.period_deposits', '0')
            ->assertJsonPath('data.metrics.savings.period_withdrawals', '0')
            ->assertJsonPath('data.metrics.savings.balance_as_of_end_date', '0')
            ->assertJsonCount(11, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.0.income', '0')
            ->assertJsonPath('data.cash_flow_trend.series.0.expense', '0');

        $days = $response->json('data.weekly_spending_pattern.days');

        $this->assertCount(7, $days);
        $this->assertSame(
            11,
            array_sum(array_column($days, 'days_in_period'))
        );

        foreach ($days as $day) {
            $this->assertSame('0', $day['average_amount']);
            $this->assertSame(0, $day['transaction_count']);
        }
    }

    public function test_chart_interval_follows_period_length(): void
    {
        $this->freeze();

        $user = $this->user();

        // 45 days -> daily.
        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-10-01&end_date=2026-11-14')
            ->assertOk()
            ->assertJsonPath('data.cash_flow_trend.interval', 'day')
            ->assertJsonCount(45, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.0.period', '2026-10-01')
            ->assertJsonPath('data.cash_flow_trend.series.44.period', '2026-11-14');

        // 46 days -> weekly.
        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-10-01&end_date=2026-11-15')
            ->assertOk()
            ->assertJsonPath('data.cash_flow_trend.interval', 'week')
            ->assertJsonCount(7, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.0.period', '2026-09-28')
            ->assertJsonPath('data.cash_flow_trend.series.6.period', '2026-11-09');

        // 181 days -> monthly.
        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-05-01&end_date=2026-10-28')
            ->assertOk()
            ->assertJsonPath('data.cash_flow_trend.interval', 'month')
            ->assertJsonCount(6, 'data.cash_flow_trend.series')
            ->assertJsonPath('data.cash_flow_trend.series.0.period', '2026-05')
            ->assertJsonPath('data.cash_flow_trend.series.5.period', '2026-10');
    }

    public function test_weekly_pattern_is_not_biased_by_weekday_occurrence(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');

        // November 1st 2026 is a Sunday; November 5th is a Thursday.
        $this->transaction($user, 'expense', $food, 100000, '2026-11-01');
        $this->transaction($user, 'expense', $food, 100000, '2026-11-05');

        $response = $this->actingAs($user)
            ->getJson('/api/analysis/trends');

        $response->assertOk();

        $days = collect($response->json('data.weekly_spending_pattern.days'))
            ->keyBy('weekday_number');

        // Monday (index 1) appears four times and has no spending.
        $this->assertSame(4, $days[1]['days_in_period']);
        $this->assertSame('0', $days[1]['average_amount']);

        // Thursday appears three times, so 100.000 / 3.
        $this->assertSame(3, $days[4]['days_in_period']);
        $this->assertSame('100000', $days[4]['total_amount']);
        $this->assertSame('33333', $days[4]['average_amount']);

        // Sunday appears four times, so 100.000 / 4.
        $this->assertSame(4, $days[7]['days_in_period']);
        $this->assertSame('100000', $days[7]['total_amount']);
        $this->assertSame('25000', $days[7]['average_amount']);
    }

    public function test_inactive_category_still_appears_in_peak_expense(): void
    {
        $this->freeze();

        $user = $this->user();
        $inactive = $this->category($user, 'Old Hobby', 'expense', false);

        $this->transaction($user, 'expense', $inactive, 80000, '2026-11-10');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends')
            ->assertOk()
            ->assertJsonPath('data.metrics.peak_expense.amount', '80000')
            ->assertJsonPath('data.metrics.peak_expense.category.name', 'Old Hobby');
    }

    public function test_invalid_date_ranges_are_rejected(): void
    {
        $this->freeze();

        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?end_date=2026-11-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-02-31&end_date=2026-03-05')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-20&end_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->actingAs($user)
            ->getJson('/api/analysis/trends?start_date=2026-11-01&end_date=2026-11-26')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }
}
