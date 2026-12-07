<?php

namespace Tests\Feature\Analysis;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalysisSummaryApiTest extends TestCase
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
        string $icon = 'utensils'
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => $icon,
            'is_active' => true,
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
            'category_id' => $isSaving ? null : $category?->id,
            'savings_goal_id' => $isSaving
                ? $extra['savings_goal_id']
                : null,
            'type' => $type,
            'saving_action' => $isSaving
                ? $extra['saving_action']
                : null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => ucfirst($type),
            'notes' => null,
        ]);
    }

    public function test_guest_cannot_access_analysis_summary(): void
    {
        $this->getJson('/api/analysis/summary')
            ->assertUnauthorized();
    }

    public function test_summary_calculates_expense_income_and_category_breakdown(): void
    {
        $this->freeze();

        $user = $this->user();

        $income = $this->category(
            $user,
            'Gaji',
            'income',
            'wallet'
        );

        $food = $this->category(
            $user,
            'Makan',
            'expense',
            'utensils'
        );

        $entertainment = $this->category(
            $user,
            'Hiburan',
            'expense',
            'heart'
        );

        $this->transaction(
            $user,
            'income',
            $income,
            500000,
            '2026-11-05'
        );

        $this->transaction(
            $user,
            'expense',
            $food,
            100000,
            '2026-11-05'
        );

        $this->transaction(
            $user,
            'expense',
            $entertainment,
            120000,
            '2026-11-10'
        );

        // Previous comparison period.
        $this->transaction(
            $user,
            'expense',
            $entertainment,
            100000,
            '2026-10-10'
        );

        // Future transaction must not enter the default period.
        $this->transaction(
            $user,
            'expense',
            $food,
            700000,
            '2026-11-26'
        );

        // Savings allocation is excluded from income and expense.
        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 1000000,
            'status' => 'active',
        ]);

        $this->transaction(
            $user,
            'saving',
            null,
            50000,
            '2026-11-10',
            [
                'savings_goal_id' => $goal->id,
                'saving_action' => 'deposit',
            ]
        );

        $this->actingAs($user);

        $this->getJson('/api/analysis/summary')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period.start_date', '2026-11-01')
            ->assertJsonPath('data.period.end_date', '2026-11-25')
            ->assertJsonPath('data.comparison_period.start_date', '2026-10-01')
            ->assertJsonPath('data.comparison_period.end_date', '2026-10-25')
            ->assertJsonPath('data.summary.total_income.amount', '500000')
            ->assertJsonPath('data.summary.total_expense.amount', '220000')
            ->assertJsonPath('data.summary.net_cash_flow', '280000')
            ->assertJsonPath('data.expense_breakdown.total_amount', '220000')
            ->assertJsonCount(2, 'data.expense_breakdown.categories')
            ->assertJsonPath('data.expense_breakdown.categories.0.name', 'Hiburan')
            ->assertJsonPath('data.expense_breakdown.categories.0.icon', 'heart')
            ->assertJsonPath('data.expense_breakdown.categories.0.amount', '120000')
            ->assertJsonPath('data.insight.type', 'expense_category_increase')
            ->assertJsonPath('data.insight.category.name', 'Hiburan')
            ->assertJsonPath('data.insight.change_percent', 20)
            ->assertJsonCount(3, 'data.monthly_comparison.series')
            ->assertJsonPath('data.monthly_comparison.series.2.period', '2026-11')
            ->assertJsonPath('data.monthly_comparison.series.2.income', '500000')
            ->assertJsonPath('data.monthly_comparison.series.2.expense', '220000');
    }

    public function test_custom_date_range_is_applied_inclusively(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');

        $this->transaction($user, 'expense', $food, 9000, '2026-11-09');
        $this->transaction($user, 'expense', $food, 10000, '2026-11-10');
        $this->transaction($user, 'expense', $food, 20000, '2026-11-20');
        $this->transaction($user, 'expense', $food, 30000, '2026-11-21');

        $this->actingAs($user)
            ->getJson('/api/analysis/summary?start_date=2026-11-10&end_date=2026-11-20')
            ->assertOk()
            ->assertJsonPath('data.period.start_date', '2026-11-10')
            ->assertJsonPath('data.period.end_date', '2026-11-20')
            ->assertJsonPath('data.summary.total_expense.amount', '30000');
    }

    public function test_custom_date_range_requires_both_dates(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/analysis/summary?start_date=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->actingAs($user)
            ->getJson('/api/analysis/summary?end_date=2026-11-20')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('start_date');
    }

    public function test_future_or_reversed_date_range_is_rejected(): void
    {
        $this->freeze();

        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/analysis/summary?start_date=2026-11-01&end_date=2026-11-26')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');

        $this->getJson('/api/analysis/summary?start_date=2026-11-20&end_date=2026-11-10')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    public function test_analysis_does_not_leak_another_users_transactions(): void
    {
        $this->freeze();

        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $ownerCategory = $this->category($owner, 'Owner Food', 'expense');
        $otherCategory = $this->category($other, 'Other Food', 'expense');

        $this->transaction(
            $owner,
            'expense',
            $ownerCategory,
            100000,
            '2026-11-10'
        );

        $this->transaction(
            $other,
            'expense',
            $otherCategory,
            900000,
            '2026-11-10'
        );

        $this->actingAs($owner);

        $response = $this->getJson('/api/analysis/summary');

        $response->assertOk()
            ->assertJsonPath('data.summary.total_expense.amount', '100000')
            ->assertJsonPath('data.expense_breakdown.total_amount', '100000');

        $this->assertStringNotContainsString(
            'Other Food',
            $response->getContent()
        );
    }

    public function test_summary_includes_uncategorized_expenses_in_breakdown_and_insight(): void
    {
        $this->freeze();

        $user = $this->user();

        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');

        // Current period: November.
        $this->transaction($user, 'expense', $food, 400000, '2026-11-05');
        $this->transaction($user, 'expense', $transport, 300000, '2026-11-10');
        $this->transaction($user, 'expense', null, 300000, '2026-11-15');

        // Previous period: October.
        $this->transaction($user, 'expense', $food, 400000, '2026-10-05');
        $this->transaction($user, 'expense', null, 200000, '2026-10-15');

        $this->actingAs($user);

        $response = $this->getJson('/api/analysis/summary');

        $response->assertOk()
            ->assertJsonPath(
                'data.summary.total_expense.amount',
                '1000000'
            )
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '1000000'
            )
            ->assertJsonFragment([
                'category_id' => null,
                'name' => 'Tanpa Kategori',
                'icon' => null,
                'amount' => '300000',
                'transaction_count' => 1,
                'percentage' => 30,
            ])
            ->assertJsonPath(
                'data.insight.category.id',
                null
            )
            ->assertJsonPath(
                'data.insight.category.name',
                'Tanpa Kategori'
            );

        $categories = $response->json(
            'data.expense_breakdown.categories'
        );

        $this->assertEquals(
            100,
            round(array_sum(array_column($categories, 'percentage')), 2)
        );
    }
}
