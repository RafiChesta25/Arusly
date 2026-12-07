<?php

namespace Tests\Feature\Dashboard;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DashboardInsightTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email = 'insight@example.com'): User
    {
        return User::create([
            'name' => 'Insight User',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function category(User $user, string $name, string $type = 'expense'): Category
    {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => 'utensils',
            'is_active' => true,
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

    private function goal(
        User $user,
        string $name,
        int $target,
        ?string $deadline = null
    ): SavingsGoal {
        return $user->savingsGoals()->create([
            'name' => $name,
            'target_amount' => $target,
            'deadline' => $deadline,
            'status' => 'active',
        ]);
    }

    private function budget(
        User $user,
        int $limit,
        string $name = 'Anggaran Bulanan'
    ): void {
        $user->budgets()->create([
            'category_id' => null,
            'scope' => 'overall',
            'name' => $name,
            'amount_limit' => $limit,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);
    }

    private function freeze(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    }

    private function dashboard(User $user): TestResponse
    {
        $this->actingAs($user);

        return $this->getJson('/api/dashboard');
    }

    public function test_positive_cash_flow_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 1000000, '2026-11-23');
        $this->tx($user, 'expense', $expense, 400000, '2026-11-23');

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'cash_flow_positive')
            ->assertJsonPath('data.insight.income', '1000000')
            ->assertJsonPath('data.insight.expense', '400000')
            ->assertJsonPath('data.insight.net_amount', '600000');
    }

    public function test_negative_cash_flow_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 300000, '2026-11-23');
        $this->tx($user, 'expense', $expense, 800000, '2026-11-23');

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'cash_flow_negative')
            ->assertJsonPath('data.insight.net_amount', '-500000');
    }

    public function test_no_transactions_insight(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'no_transactions');
    }

    public function test_expense_increase_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 2000000, '2026-11-01');
        $this->tx($user, 'expense', $expense, 600000, '2026-11-10');
        $this->tx($user, 'expense', $expense, 400000, '2026-10-10');

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'expense_increase')
            ->assertJsonPath('data.insight.current_amount', '600000')
            ->assertJsonPath('data.insight.previous_amount', '400000')
            ->assertJsonPath('data.insight.change_percent', 50);
    }

    public function test_expense_decrease_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 2000000, '2026-11-01');
        $this->tx($user, 'expense', $expense, 300000, '2026-11-10');
        $this->tx($user, 'expense', $expense, 500000, '2026-10-10');

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'expense_decrease')
            ->assertJsonPath('data.insight.current_amount', '300000')
            ->assertJsonPath('data.insight.previous_amount', '500000')
            ->assertJsonPath('data.insight.change_percent', -40);
    }

    public function test_budget_near_limit_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 2000000, '2026-11-01');
        $this->tx($user, 'expense', $expense, 900000, '2026-11-10');
        $this->budget($user, 1000000);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'budget_near')
            ->assertJsonPath('data.insight.usage_percentage', 90)
            ->assertJsonPath('data.insight.budget_name', 'Anggaran Bulanan');
    }

    public function test_budget_over_limit_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 2000000, '2026-11-01');
        $this->tx($user, 'expense', $expense, 1200000, '2026-11-10');
        $this->budget($user, 1000000);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'budget_over')
            ->assertJsonPath('data.insight.usage_percentage', 120);
    }

    public function test_budget_at_exactly_limit_is_near_not_over(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 2000000, '2026-11-01');
        $this->tx($user, 'expense', $expense, 1000000, '2026-11-10');
        $this->budget($user, 1000000);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'budget_near')
            ->assertJsonPath('data.insight.usage_percentage', 100);
    }

    public function test_savings_goal_reached_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $completed = $this->goal($user, 'Laptop', 100000, '2027-01-01');
        $incomplete = $this->goal($user, 'Liburan', 200000, '2027-06-01');

        $this->tx($user, 'saving', null, 100000, '2026-11-10', [
            'savings_goal_id' => $completed->id,
            'saving_action' => 'deposit',
        ]);
        $this->tx($user, 'saving', null, 50000, '2026-11-10', [
            'savings_goal_id' => $incomplete->id,
            'saving_action' => 'deposit',
        ]);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'savings_goal_reached')
            ->assertJsonPath('data.insight.goal_name', 'Laptop')
            ->assertJsonPath('data.insight.progress_percentage', 100);
    }

    public function test_savings_goal_overdue_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 'Motor', 100000, '2026-11-01');

        $this->tx($user, 'saving', null, 50000, '2026-11-10', [
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
        ]);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'savings_goal_overdue')
            ->assertJsonPath('data.insight.goal_name', 'Motor')
            ->assertJsonPath('data.insight.progress_percentage', 50);
    }

    public function test_all_savings_goals_completed_insight(): void
    {
        $this->freeze();
        $user = $this->user();
        $first = $this->goal($user, 'Laptop', 100000, '2026-11-01');
        $second = $this->goal($user, 'Liburan', 200000, '2026-11-01');

        $this->tx($user, 'saving', null, 100000, '2026-11-10', [
            'savings_goal_id' => $first->id,
            'saving_action' => 'deposit',
        ]);
        $this->tx($user, 'saving', null, 200000, '2026-11-10', [
            'savings_goal_id' => $second->id,
            'saving_action' => 'deposit',
        ]);

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'savings_goals_completed');
    }

    public function test_insight_is_isolated_per_user(): void
    {
        $this->freeze();
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');

        $ownerGoal = $this->goal($owner, 'Owner Goal', 100000, '2026-11-01');
        $this->tx($owner, 'saving', null, 50000, '2026-11-10', [
            'savings_goal_id' => $ownerGoal->id,
            'saving_action' => 'deposit',
        ]);

        $income = $this->category($intruder, 'Salary', 'income');
        $expense = $this->category($intruder, 'Food', 'expense');
        $this->tx($intruder, 'income', $income, 1000000, '2026-11-23');
        $this->tx($intruder, 'expense', $expense, 100000, '2026-11-23');

        $response = $this->dashboard($intruder);

        $response->assertOk()
            ->assertJsonPath('data.insight.type', 'cash_flow_positive');

        $this->assertStringNotContainsString('Owner Goal', $response->getContent());
    }

    public function test_no_data_does_not_cause_error(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.balances.total_balance.amount', '0')
            ->assertJsonPath('data.savings_goal', null)
            ->assertJsonPath('data.insight.type', 'no_transactions');
    }

    public function test_no_budget_warning_without_budgets(): void
    {
        $this->freeze();
        $user = $this->user();
        $income = $this->category($user, 'Salary', 'income');
        $expense = $this->category($user, 'Food', 'expense');

        $this->tx($user, 'income', $income, 1000000, '2026-11-23');
        $this->tx($user, 'expense', $expense, 100000, '2026-11-23');

        $this->dashboard($user)->assertOk()
            ->assertJsonPath('data.insight.type', 'cash_flow_positive')
            ->assertJsonMissingPath('data.insight.budget_id');
    }
}
