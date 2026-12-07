<?php

namespace Tests\Feature\Dashboard;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email = 'owner@example.com'): User
    {
        return User::create([
            'name' => 'Kafka Aulia',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function category(
        User $user,
        string $name,
        string $type,
        bool $active = true,
        string $icon = 'utensils'
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => $icon,
            'is_active' => $active,
        ]);
    }

    private function tx(
        User $user,
        string $type,
        ?Category $category,
        int $amount,
        string $date,
        array $extra = []
    ): Transaction {
        $isSaving = $type === 'saving';

        return $user->transactions()->create(array_merge([
            'category_id' => $isSaving ? null : $category?->id,
            'savings_goal_id' => $isSaving ? ($extra['savings_goal_id'] ?? null) : null,
            'type' => $type,
            'saving_action' => $isSaving ? ($extra['saving_action'] ?? 'deposit') : null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => $extra['description'] ?? ucfirst($type),
            'notes' => null,
        ], $extra));
    }

    private function freeze(string $date = '2026-11-23 10:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($date, 'Asia/Jakarta'));
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();
    }

    public function test_invalid_chart_period_gets_422(): void
    {
        $this->freeze();
        $user = $this->user();
        $this->actingAs($user);

        $this->getJson('/api/dashboard?chart_period=90d')
            ->assertStatus(422)
            ->assertJsonValidationErrors('chart_period');
    }

    public function test_new_user_gets_zero_balances(): void
    {
        $this->freeze();
        $user = $this->user();
        $this->actingAs($user);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.name', $user->name)
            ->assertJsonPath('data.user.has_profile_photo', $user->profile_photo_path !== null)
            ->assertJsonPath('data.balances.total_balance.amount', '0')
            ->assertJsonPath('data.balances.total_balance.previous_amount', '0')
            ->assertJsonPath('data.balances.total_balance.change_amount', '0')
            ->assertJsonPath('data.balances.total_balance.change_percent', null)
            ->assertJsonPath('data.balances.total_balance.trend', 'unchanged')
            ->assertJsonPath('data.balances.total_balance.comparison_status', 'no_baseline')
            ->assertJsonPath('data.balances.available_balance', '0')
            ->assertJsonPath('data.balances.currency', 'IDR')
            ->assertJsonPath('data.balances.comparison.current_as_of_date', '2026-11-23')
            ->assertJsonPath('data.balances.comparison.previous_as_of_date', '2026-10-23')
            ->assertJsonPath('meta.timezone', 'Asia/Jakarta')
            ->assertJsonPath('meta.today', '2026-11-23')
            ->assertJsonPath('meta.chart_period', '7d');
    }

    public function test_balances_compare_cumulative_totals_with_previous_month(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 1000000, '2026-10-05');
        $this->tx($user, 'expense', $expense, 100000, '2026-10-20');
        $this->tx($user, 'income', $income, 200000, '2026-11-02');
        $this->tx($user, 'expense', $expense, 50000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '1050000')
            ->assertJsonPath('data.balances.total_balance.previous_amount', '900000')
            ->assertJsonPath('data.balances.total_balance.change_amount', '150000')
            ->assertJsonPath('data.balances.total_balance.change_percent', 16.67)
            ->assertJsonPath('data.balances.total_balance.trend', 'increased')
            ->assertJsonPath('data.balances.total_balance.comparison_status', 'available');
    }

    public function test_negative_previous_balance_sets_negative_baseline_status(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        // Previous month (Oct 2026): net balance is negative (-200,000)
        $this->tx($user, 'income', $income, 100000, '2026-10-05');
        $this->tx($user, 'expense', $expense, 300000, '2026-10-20');
        // Current month (Nov 2026): net balance improves to -50,000 (change_amount = +150,000)
        $this->tx($user, 'income', $income, 150000, '2026-11-02');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '-50000')
            ->assertJsonPath('data.balances.total_balance.previous_amount', '-200000')
            ->assertJsonPath('data.balances.total_balance.change_amount', '150000')
            ->assertJsonPath('data.balances.total_balance.change_percent', null)
            ->assertJsonPath('data.balances.total_balance.trend', 'increased')
            ->assertJsonPath('data.balances.total_balance.comparison_status', 'negative_baseline');
    }

    public function test_available_balance_becomes_negative_when_expense_exceeds_unallocated_balance(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');
        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 6000000,
            'status' => 'active',
        ]);

        // 1. Income 300,000
        $this->tx($user, 'income', $income, 300000, '2026-11-01');
        // 2. Deposit tabungan 300,000 (valid because available balance was 300,000)
        $this->tx($user, 'saving', null, 300000, '2026-11-02', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);
        // 3. Expense 300,000
        $this->tx($user, 'expense', $expense, 300000, '2026-11-03');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '0')
            ->assertJsonPath('data.balances.savings_balance.amount', '300000')
            ->assertJsonPath('data.balances.available_balance', '-300000');
    }

    public function test_monthly_summary_uses_equivalent_previous_period(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 3000000, '2026-11-01');
        $this->tx($user, 'income', $income, 500000, '2026-11-23');
        $this->tx($user, 'expense', $expense, 1000000, '2026-11-10');
        $this->tx($user, 'expense', $expense, 20000, '2026-11-24');
        $this->tx($user, 'income', $income, 1000000, '2026-10-01');
        $this->tx($user, 'income', $income, 2000000, '2026-10-23');
        $this->tx($user, 'income', $income, 999999, '2026-10-24');
        $this->tx($user, 'expense', $expense, 1100000, '2026-10-15');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.monthly_summary.period.start_date', '2026-11-01')
            ->assertJsonPath('data.monthly_summary.period.end_date', '2026-11-23')
            ->assertJsonPath('data.monthly_summary.comparison_period.start_date', '2026-10-01')
            ->assertJsonPath('data.monthly_summary.comparison_period.end_date', '2026-10-23')
            ->assertJsonPath('data.monthly_summary.income.amount', '3500000')
            ->assertJsonPath('data.monthly_summary.income.previous_amount', '3000000')
            ->assertJsonPath('data.monthly_summary.income.change_percent', 16.67)
            ->assertJsonPath('data.monthly_summary.expense.amount', '1000000')
            ->assertJsonPath('data.monthly_summary.expense.previous_amount', '1100000')
            ->assertJsonPath('data.monthly_summary.expense.change_percent', -9.09);
    }

    public function test_chart_7d_has_seven_daily_buckets_including_empty_days(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');
        $this->tx($user, 'income', $income, 500000, '2026-11-17');
        $this->tx($user, 'expense', $expense, 200000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard?chart_period=7d')->assertOk()
            ->assertJsonPath('data.chart.period', '7d')
            ->assertJsonPath('data.chart.interval', 'day')
            ->assertJsonPath('data.chart.from', '2026-11-17')
            ->assertJsonPath('data.chart.to', '2026-11-23')
            ->assertJsonCount(7, 'data.chart.series')
            ->assertJsonPath('data.chart.series.0.period', '2026-11-17')
            ->assertJsonPath('data.chart.series.0.income', '500000')
            ->assertJsonPath('data.chart.series.0.expense', '0')
            ->assertJsonPath('data.chart.series.6.period', '2026-11-23')
            ->assertJsonPath('data.chart.series.6.income', '0')
            ->assertJsonPath('data.chart.series.6.expense', '200000');
    }

    public function test_chart_30d_has_thirty_buckets_and_1y_has_twelve_months(): void
    {
        $this->freeze();
        $user = $this->user();
        $this->actingAs($user);

        $this->getJson('/api/dashboard?chart_period=30d')->assertOk()
            ->assertJsonPath('data.chart.interval', 'day')
            ->assertJsonPath('data.chart.from', '2026-10-25')
            ->assertJsonCount(30, 'data.chart.series');

        $this->getJson('/api/dashboard?chart_period=1y')->assertOk()
            ->assertJsonPath('data.chart.interval', 'month')
            ->assertJsonPath('data.chart.from', '2025-12-01')
            ->assertJsonPath('data.chart.series.0.period', '2025-12')
            ->assertJsonPath('data.chart.series.11.period', '2026-11')
            ->assertJsonCount(12, 'data.chart.series');
    }

    public function test_saving_transactions_are_absent_from_chart(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 6000000,
            'status' => 'active',
        ]);
        $this->tx($user, 'saving', null, 500000, '2026-11-23', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard?chart_period=7d')->assertOk()
            ->assertJsonPath('data.chart.series.6.income', '0')
            ->assertJsonPath('data.chart.series.6.expense', '0');
    }

    public function test_expense_breakdown_groups_month_to_date_expenses(): void
    {
        $this->freeze();
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');
        $old = $this->category($user, 'Old', 'expense', false);

        $this->tx($user, 'expense', $food, 380000, '2026-11-02');
        $this->tx($user, 'expense', $transport, 204000, '2026-11-05');
        $this->tx($user, 'expense', $old, 400000, '2026-11-06');
        $this->tx($user, 'expense', $food, 999000, '2026-10-31');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.expense_breakdown.period', 'month_to_date')
            ->assertJsonPath('data.expense_breakdown.total_amount', '984000')
            ->assertJsonCount(3, 'data.expense_breakdown.categories')
            ->assertJsonPath('data.expense_breakdown.categories.0.name', 'Old')
            ->assertJsonPath('data.expense_breakdown.categories.0.amount', '400000')
            ->assertJsonPath('data.expense_breakdown.categories.0.percentage', 40.65)
            ->assertJsonPath('data.expense_breakdown.categories.1.name', 'Food')
            ->assertJsonPath('data.expense_breakdown.categories.1.percentage', 38.62)
            ->assertJsonPath('data.expense_breakdown.categories.2.name', 'Transport')
            ->assertJsonPath('data.expense_breakdown.categories.2.percentage', 20.73);
    }

    public function test_expense_breakdown_is_empty_without_expenses(): void
    {
        $this->freeze();
        $user = $this->user();
        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.expense_breakdown.total_amount', '0')
            ->assertJsonPath('data.expense_breakdown.categories', []);
    }

    public function test_recent_transactions_order_and_shape_cover_all_types(): void
    {
        $this->freeze();

        $user = $this->user();
        $income = $this->category(
            $user,
            'Salary',
            'income',
            true,
            'coffee'
        );

        $expense = $this->category(
            $user,
            'Food',
            'expense'
        );

        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 6000000,
            'status' => 'active',
        ]);

        $older = $this->tx(
            $user,
            'expense',
            $expense,
            28000,
            '2026-11-22',
            ['description' => 'Makan siang']
        );

        $sameDayA = $this->tx(
            $user,
            'saving',
            null,
            500000,
            '2026-11-23',
            [
                'savings_goal_id' => $goal->id,
                'saving_action' => 'deposit',
                'description' => 'Setoran',
            ]
        );

        $sameDayB = $this->tx(
            $user,
            'income',
            $income,
            750000,
            '2026-11-23',
            ['description' => 'Gaji']
        );

        $this->actingAs($user);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonCount(3, 'data.recent_transactions')
            ->assertJsonPath('data.recent_transactions.0.id', $sameDayB->id)
            ->assertJsonPath('data.recent_transactions.0.type', 'income')
            ->assertJsonPath('data.recent_transactions.0.saving_action', null)
            ->assertJsonPath('data.recent_transactions.0.amount', '750000')
            ->assertJsonPath('data.recent_transactions.0.category.name', 'Salary')
            ->assertJsonPath('data.recent_transactions.0.savings_goal', null)
            ->assertJsonPath('data.recent_transactions.1.id', $sameDayA->id)
            ->assertJsonPath('data.recent_transactions.1.type', 'saving')
            ->assertJsonPath('data.recent_transactions.1.saving_action', 'deposit')
            ->assertJsonPath('data.recent_transactions.1.category', null)
            ->assertJsonPath('data.recent_transactions.1.savings_goal.name', 'Laptop')
            ->assertJsonPath('data.recent_transactions.2.id', $older->id)
            ->assertJsonPath('data.recent_transactions.0.category.icon', 'coffee')
            ->assertJsonPath('data.recent_transactions.2.category.icon', 'utensils');
    }

    public function test_recent_transactions_exclude_transactions_after_today(): void
    {
        $this->freeze('2026-11-23 10:00');
        $user = $this->user();
        $expense = $this->category($user, 'Food', 'expense');

        $older = $this->tx($user, 'expense', $expense, 10000, '2026-11-22', [
            'description' => 'Yesterday expense',
        ]);
        $today = $this->tx($user, 'expense', $expense, 20000, '2026-11-23', [
            'description' => 'Today expense',
        ]);
        $future = $this->tx($user, 'expense', $expense, 30000, '2026-11-24', [
            'description' => 'Future expense',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonCount(2, 'data.recent_transactions')
            ->assertJsonPath('data.recent_transactions.0.id', $today->id)
            ->assertJsonPath('data.recent_transactions.1.id', $older->id)
            ->assertJsonMissing(['id' => $future->id]);
    }

    public function test_recent_transactions_are_limited_to_five(): void
    {
        $this->freeze();
        $user = $this->user();
        $expense = $this->category($user, 'Food', 'expense');

        foreach (range(1, 6) as $day) {
            $this->tx($user, 'expense', $expense, 10000, sprintf('2026-11-%02d', $day));
        }

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonCount(5, 'data.recent_transactions')
            ->assertJsonPath('data.recent_transactions.0.transaction_date', '2026-11-06');
    }

    public function test_savings_goal_uses_earliest_deadline_with_nulls_last(): void
    {
        $this->freeze();
        $user = $this->user();
        $user->savingsGoals()->create([
            'name' => 'No deadline',
            'target_amount' => 1000000,
            'deadline' => null,
            'status' => 'active',
        ]);
        $user->savingsGoals()->create([
            'name' => 'Paused sooner',
            'target_amount' => 1000000,
            'deadline' => '2026-11-01',
            'status' => 'paused',
        ]);
        $chosen = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'icon' => 'laptop',
            'target_amount' => 6000000,
            'deadline' => '2027-03-01',
            'status' => 'active',
        ]);
        $this->tx($user, 'saving', null, 3000000, '2026-11-10', [
            'savings_goal_id' => $chosen->id,
            'saving_action' => 'deposit',
        ]);
        $this->tx($user, 'saving', null, 500000, '2026-11-11', [
            'savings_goal_id' => $chosen->id,
            'saving_action' => 'withdrawal',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.savings_goal.name', 'Laptop')
            ->assertJsonPath('data.savings_goal.icon', 'laptop')
            ->assertJsonPath('data.savings_goal.target_amount', '6000000')
            ->assertJsonPath('data.savings_goal.accumulated_amount', '2500000')
            ->assertJsonPath('data.savings_goal.remaining_amount', '3500000')
            ->assertJsonPath('data.savings_goal.progress_percentage', 41.67)
            ->assertJsonPath('data.savings_goal.deadline', '2027-03-01');
    }

    public function test_savings_goal_is_null_without_active_goal(): void
    {
        $this->freeze();
        $user = $this->user();
        $user->savingsGoals()->create([
            'name' => 'Archived',
            'target_amount' => 1000000,
            'status' => 'archived',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.savings_goal', null);
    }

    public function test_savings_goal_progress_is_capped_at_100(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 6000000,
            'status' => 'active',
        ]);
        $this->tx($user, 'saving', null, 7000000, '2026-11-10', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.savings_goal.accumulated_amount', '7000000')
            ->assertJsonPath('data.savings_goal.remaining_amount', '0')
            ->assertJsonPath('data.savings_goal.progress_percentage', 100);
    }

    public function test_overdue_active_goal_still_selected(): void
    {
        $this->freeze();
        $user = $this->user();
        $user->savingsGoals()->create([
            'name' => 'Later',
            'target_amount' => 1000000,
            'deadline' => '2027-01-01',
            'status' => 'active',
        ]);
        $user->savingsGoals()->create([
            'name' => 'Overdue',
            'target_amount' => 1000000,
            'deadline' => '2026-01-01',
            'status' => 'active',
        ]);

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.savings_goal.name', 'Overdue');
    }

    public function test_insight_picks_largest_expense_increase_over_previous_week(): void
    {
        $this->freeze();
        $user = $this->user();
        $fun = $this->category($user, 'Hiburan', 'expense');
        $food = $this->category($user, 'Food', 'expense');
        $salary = $this->category($user, 'Salary', 'income');

        $this->tx($user, 'income', $salary, 1000000, '2026-11-23');
        $this->tx($user, 'expense', $fun, 200000, '2026-11-16');
        $this->tx($user, 'expense', $food, 100000, '2026-11-16');
        $this->tx($user, 'expense', $fun, 260000, '2026-11-23');
        $this->tx($user, 'expense', $food, 150000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.insight.type', 'expense_category_increase')
            ->assertJsonPath('data.insight.message', 'Pengeluaran kategori Hiburan meningkat 30% dibandingkan minggu lalu.')
            ->assertJsonPath('data.insight.category.name', 'Hiburan')
            ->assertJsonPath('data.insight.current_amount', '260000')
            ->assertJsonPath('data.insight.previous_amount', '200000')
            ->assertJsonPath('data.insight.change_amount', '60000')
            ->assertJsonPath('data.insight.change_percent', 30)
            ->assertJsonPath('data.insight.period.start_date', '2026-11-23')
            ->assertJsonPath('data.insight.period.end_date', '2026-11-23')
            ->assertJsonPath('data.insight.comparison_period.start_date', '2026-11-16')
            ->assertJsonPath('data.insight.comparison_period.end_date', '2026-11-16');
    }

    public function test_insight_does_not_fake_expense_comparison_without_baseline(): void
    {
        $this->freeze();
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $salary = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $salary, 500000, '2026-11-23');
        $this->tx($user, 'expense', $food, 100000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.insight.type', 'cash_flow_positive')
            ->assertJsonMissingPath('data.insight.change_percent');
    }

    public function test_insight_message_trims_trailing_percent_decimals(): void
    {
        $this->freeze();
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $salary = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $salary, 1000000, '2026-11-23');
        $this->tx($user, 'expense', $food, 200000, '2026-11-16');
        $this->tx($user, 'expense', $food, 241000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.insight.change_percent', 20.5)
            ->assertJsonPath('data.insight.message', 'Pengeluaran kategori Food meningkat 20.5% dibandingkan minggu lalu.');
    }

    public function test_insight_uses_week_to_date_periods(): void
    {
        $this->freeze('2026-11-26 10:00');
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $salary = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $salary, 1000000, '2026-11-26');
        $this->tx($user, 'expense', $food, 100000, '2026-11-17');
        $this->tx($user, 'expense', $food, 150000, '2026-11-26');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.insight.period.start_date', '2026-11-23')
            ->assertJsonPath('data.insight.period.end_date', '2026-11-26')
            ->assertJsonPath('data.insight.comparison_period.start_date', '2026-11-16')
            ->assertJsonPath('data.insight.comparison_period.end_date', '2026-11-19');
    }

    public function test_dashboard_never_leaks_another_users_data(): void
    {
        $this->freeze();
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $ownerCategory = $this->category($owner, 'Owner Food', 'expense');
        $this->tx($owner, 'expense', $ownerCategory, 500000, '2026-11-20');
        $ownerGoal = $owner->savingsGoals()->create([
            'name' => 'Owner Goal',
            'target_amount' => 1000000,
            'deadline' => '2027-01-01',
            'status' => 'active',
        ]);
        $this->tx($owner, 'saving', null, 100000, '2026-11-20', [
            'savings_goal_id' => $ownerGoal->id,
            'saving_action' => 'deposit',
        ]);

        $this->actingAs($intruder);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '0')
            ->assertJsonPath('data.expense_breakdown.total_amount', '0')
            ->assertJsonPath('data.expense_breakdown.categories', [])
            ->assertJsonPath('data.recent_transactions', [])
            ->assertJsonPath('data.savings_goal', null)
            ->assertJsonPath('data.insight.type', 'no_transactions');
        $this->assertStringNotContainsString('Owner', $response->getContent());
    }

    public function test_transaction_dated_today_is_included_at_jakarta_midnight(): void
    {
        $this->freeze('2026-11-23 00:30');
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $income, 250000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('meta.today', '2026-11-23')
            ->assertJsonPath('data.balances.total_balance.amount', '250000');
    }

    public function test_transaction_after_today_is_excluded_from_balances(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $income, 500000, '2026-11-24');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '0')
            ->assertJsonPath('data.balances.total_balance.previous_amount', '0');
    }

    public function test_expense_breakdown_includes_uncategorized_expenses(): void
    {
        $this->freeze();

        $user = $this->user();

        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');

        $this->tx($user, 'expense', $food, 400000, '2026-11-05');
        $this->tx($user, 'expense', $transport, 300000, '2026-11-10');
        $this->tx($user, 'expense', null, 300000, '2026-11-15');

        $this->actingAs($user);

        $response = $this->getJson('/api/dashboard');

        $response->assertOk()
            ->assertJsonPath(
                'data.monthly_summary.expense.amount',
                '1000000'
            )
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '1000000'
            )
            ->assertJsonFragment([
                'category_id' => null,
                'name' => 'Tanpa Kategori',
                'amount' => '300000',
                'percentage' => 30,
            ]);

        $categories = $response->json(
            'data.expense_breakdown.categories'
        );

        $this->assertEquals(
            100,
            round(array_sum(array_column($categories, 'percentage')), 2)
        );
    }

    public function test_insight_includes_uncategorized_expense_in_weekly_comparison(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $salary = $this->category($user, 'Salary', 'income');
        $this->tx($user, 'income', $salary, 1000000, '2026-11-23');

        $this->tx($user, 'expense', null, 200000, '2026-11-16');
        $this->tx($user, 'expense', null, 350000, '2026-11-23');

        $this->tx($user, 'expense', $food, 100000, '2026-11-16');
        $this->tx($user, 'expense', $food, 120000, '2026-11-23');

        $this->actingAs($user);

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath(
                'data.insight.category.id',
                null
            )
            ->assertJsonPath(
                'data.insight.category.name',
                'Tanpa Kategori'
            )
            ->assertJsonPath(
                'data.insight.current_amount',
                '350000'
            )
            ->assertJsonPath(
                'data.insight.previous_amount',
                '200000'
            )
            ->assertJsonPath(
                'data.insight.change_amount',
                '150000'
            );
    }
}
