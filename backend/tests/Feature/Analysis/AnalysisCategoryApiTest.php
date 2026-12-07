<?php

namespace Tests\Feature\Analysis;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalysisCategoryApiTest extends TestCase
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
        string $type = 'expense',
        bool $active = true
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => 'tag',
            'is_active' => $active,
        ]);
    }

    private function transaction(
        User $user,
        string $type,
        ?Category $category,
        int $amount,
        string $date
    ): Transaction {
        return $user->transactions()->create([
            'category_id' => $category?->id,
            'savings_goal_id' => null,
            'type' => $type,
            'saving_action' => null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => ucfirst($type),
            'notes' => null,
        ]);
    }

    private function categoryBudget(
        User $user,
        Category $category,
        int $limit,
        string $start = '2026-11-01',
        string $end = '2026-11-25'
    ): Budget {
        return $user->budgets()->create([
            'category_id' => $category->id,
            'scope' => 'category',
            'name' => 'Budget '.$category->name,
            'amount_limit' => $limit,
            'period_start' => $start,
            'period_end' => $end,
        ]);
    }

    private function overallBudget(User $user): Budget
    {
        return $user->budgets()->create([
            'category_id' => null,
            'scope' => 'overall',
            'name' => 'Overall Budget',
            'amount_limit' => 1000000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-25',
        ]);
    }

    public function test_guest_cannot_access_analysis_categories(): void
    {
        $this->getJson('/api/analysis/categories')
            ->assertUnauthorized();
    }

    public function test_categories_calculates_expense_income_and_budget_metrics(): void
    {
        $this->freeze();

        $user = $this->user();

        $food = $this->category($user, 'Makanan');
        $transport = $this->category($user, 'Transportasi');
        $salary = $this->category($user, 'Gaji', 'income');

        $this->transaction(
            $user,
            'expense',
            $food,
            90000,
            '2026-11-05'
        );

        $this->transaction(
            $user,
            'expense',
            $transport,
            110000,
            '2026-11-10'
        );

        $this->transaction(
            $user,
            'income',
            $salary,
            500000,
            '2026-11-15'
        );

        $this->categoryBudget($user, $food, 100000);
        $this->categoryBudget($user, $transport, 100000);

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.period.start_date', '2026-11-01')
            ->assertJsonPath('data.period.end_date', '2026-11-25')

            // Kartu statistik.
            ->assertJsonPath(
                'data.metrics.largest_expense_category.name',
                'Transportasi'
            )
            ->assertJsonPath(
                'data.metrics.largest_expense_category.amount',
                '110000'
            )
            ->assertJsonPath(
                'data.metrics.active_category_count.total',
                3
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget.name',
                'Makanan'
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget.usage_percentage',
                90
            )
            ->assertJsonPath(
                'data.metrics.largest_income_category.name',
                'Gaji'
            )

            // Distribusi pengeluaran.
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '200000'
            )
            ->assertJsonPath(
                'data.expense_breakdown.categories.0.name',
                'Transportasi'
            )
            ->assertJsonPath(
                'data.expense_breakdown.categories.0.percentage',
                55
            )

            // Rincian anggaran.
            ->assertJsonPath(
                'data.budget_breakdown.has_category_budgets',
                true
            )
            ->assertJsonPath(
                'data.budget_breakdown.has_period_category_budgets',
                true
            );
    }

    public function test_overall_budget_is_not_used_as_category_budget(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Makanan');

        $this->transaction(
            $user,
            'expense',
            $food,
            75000,
            '2026-11-10'
        );

        // Pengguna hanya memiliki anggaran keseluruhan.
        $this->overallBudget($user);

        $response = $this->actingAs($user)
            ->getJson('/api/analysis/categories');

        $response->assertOk()
            ->assertJsonPath(
                'data.budget_breakdown.has_category_budgets',
                false
            )
            ->assertJsonPath(
                'data.budget_breakdown.has_period_category_budgets',
                false
            )
            ->assertJsonPath(
                'data.budget_breakdown.empty_message',
                'Belum ada anggaran kategori'
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget',
                null
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.amount_limit',
                null
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.usage_percentage',
                null
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.budget_status',
                'no_category_budget'
            );

        // Pengeluaran tetap tersimpan dan terhitung.
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'category_id' => $food->id,
            'type' => 'expense',
            'amount' => 75000,
        ]);

        $this->assertDatabaseCount('budgets', 1);
    }

    public function test_category_without_budget_has_no_usage_percentage(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Makanan');

        $this->transaction(
            $user,
            'expense',
            $food,
            50000,
            '2026-11-10'
        );

        $this->categoryBudget($user, $food, 100000);

        $other = $this->category($user, 'Hiburan');

        $this->transaction(
            $user,
            'expense',
            $other,
            25000,
            '2026-11-12'
        );

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.name',
                'Makanan'
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.1.name',
                'Hiburan'
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.1.budget_status',
                'not_budgeted_for_period'
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.1.amount_limit',
                null
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.1.usage_percentage',
                null
            );
    }

    public function test_partial_budget_period_does_not_produce_usage_percentage(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Makanan');

        $this->transaction(
            $user,
            'expense',
            $food,
            50000,
            '2026-11-15'
        );

        // Anggaran hanya mencakup 1-20 November,
        // sedangkan periode analisis adalah 1-25 November.
        $this->categoryBudget(
            $user,
            $food,
            100000,
            '2026-11-01',
            '2026-11-20'
        );

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.budget_status',
                'partial_period_coverage'
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.usage_percentage',
                null
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget',
                null
            );
    }

    public function test_category_budget_from_another_period_is_not_substituted(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Makanan');

        $this->transaction(
            $user,
            'expense',
            $food,
            50000,
            '2026-11-10'
        );

        // Anggaran tersedia, tetapi hanya untuk Oktober.
        $this->categoryBudget(
            $user,
            $food,
            100000,
            '2026-10-01',
            '2026-10-31'
        );

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.budget_breakdown.has_category_budgets',
                true
            )
            ->assertJsonPath(
                'data.budget_breakdown.has_period_category_budgets',
                false
            )
            ->assertJsonPath(
                'data.budget_breakdown.empty_message',
                'Belum ada anggaran kategori untuk periode ini'
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget',
                null
            );
    }

    public function test_budget_usage_over_one_hundred_percent_is_not_most_suitable(): void
    {
        $this->freeze();

        $user = $this->user();

        $food = $this->category($user, 'Makanan');
        $transport = $this->category($user, 'Transportasi');

        $this->transaction(
            $user,
            'expense',
            $food,
            90000,
            '2026-11-10'
        );

        $this->transaction(
            $user,
            'expense',
            $transport,
            120000,
            '2026-11-12'
        );

        $this->categoryBudget($user, $food, 100000);
        $this->categoryBudget($user, $transport, 100000);

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.metrics.most_suitable_budget.name',
                'Makanan'
            )
            ->assertJsonPath(
                'data.metrics.most_suitable_budget.usage_percentage',
                90
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.usage_percentage',
                120
            );
    }

    public function test_most_suitable_budget_is_null_when_all_categories_exceed_budget(): void
    {
        $this->freeze();

        $user = $this->user();
        $food = $this->category($user, 'Makanan');

        $this->transaction(
            $user,
            'expense',
            $food,
            120000,
            '2026-11-10'
        );

        $this->categoryBudget($user, $food, 100000);

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.metrics.most_suitable_budget',
                null
            )
            ->assertJsonPath(
                'data.budget_breakdown.categories.0.usage_percentage',
                120
            );
    }

    public function test_categories_only_uses_authenticated_users_data(): void
    {
        $this->freeze();

        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $ownerFood = $this->category(
            $owner,
            'Owner Food'
        );

        $otherFood = $this->category(
            $other,
            'Other Food'
        );

        $this->transaction(
            $owner,
            'expense',
            $ownerFood,
            50000,
            '2026-11-10'
        );

        $this->transaction(
            $other,
            'expense',
            $otherFood,
            900000,
            '2026-11-10'
        );

        $this->categoryBudget($other, $otherFood, 1000000);

        $response = $this->actingAs($owner)
            ->getJson('/api/analysis/categories?user_id='.$other->id);

        $response->assertOk()
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '50000'
            )
            ->assertJsonPath(
                'data.metrics.active_category_count.total',
                1
            );

        $this->assertStringNotContainsString(
            'Other Food',
            $response->getContent()
        );

        $this->assertStringNotContainsString(
            '900000',
            $response->getContent()
        );
    }

    public function test_inactive_categories_are_excluded_from_active_count(): void
    {
        $this->freeze();

        $user = $this->user();

        $active = $this->category(
            $user,
            'Makanan',
            'expense',
            true
        );

        $this->category(
            $user,
            'Kategori Lama',
            'expense',
            false
        );

        $this->category(
            $user,
            'Gaji',
            'income',
            true
        );

        // Histori transaksi kategori nonaktif tetap dihitung.
        $this->transaction(
            $user,
            'expense',
            $active,
            50000,
            '2026-11-10'
        );

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.metrics.active_category_count.total',
                2
            )
            ->assertJsonPath(
                'data.metrics.active_category_count.expense',
                1
            )
            ->assertJsonPath(
                'data.metrics.active_category_count.income',
                1
            );
    }

    public function test_saving_transactions_are_excluded_from_category_analysis(): void
    {
        $this->freeze();

        $user = $this->user();

        $goal = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 1000000,
            'status' => 'active',
        ]);

        $user->transactions()->create([
            'category_id' => null,
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => 'deposit',
            'amount' => 250000,
            'transaction_date' => '2026-11-10',
            'description' => 'Tabungan laptop',
            'notes' => null,
        ]);

        $this->actingAs($user)
            ->getJson('/api/analysis/categories')
            ->assertOk()
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '0'
            )
            ->assertJsonPath(
                'data.income_breakdown.total_amount',
                '0'
            )
            ->assertJsonPath(
                'data.metrics.largest_expense_category',
                null
            )
            ->assertJsonPath(
                'data.metrics.largest_income_category',
                null
            );
    }

    public function test_uncategorized_expenses_are_included_but_excluded_from_category_budgets(): void
    {
        $this->freeze();

        $user = $this->user();

        $food = $this->category($user, 'Makanan');
        $transport = $this->category($user, 'Transportasi');

        $this->transaction(
            $user,
            'expense',
            $food,
            400000,
            '2026-11-05'
        );

        $this->transaction(
            $user,
            'expense',
            $transport,
            300000,
            '2026-11-10'
        );

        $this->transaction(
            $user,
            'expense',
            null,
            300000,
            '2026-11-15'
        );

        $this->categoryBudget($user, $food, 500000);
        $this->categoryBudget($user, $transport, 500000);

        $response = $this->actingAs($user)
            ->getJson('/api/analysis/categories');

        $response->assertOk()
            ->assertJsonPath(
                'data.expense_breakdown.total_amount',
                '1000000'
            )
            ->assertJsonFragment([
                'category_id' => null,
                'name' => 'Tanpa Kategori',
                'icon' => null,
                'is_active' => null,
                'amount' => '300000',
                'transaction_count' => 1,
                'percentage' => 30,
            ]);

        $expenses = $response->json(
            'data.expense_breakdown.categories'
        );

        $this->assertEquals(
            100,
            round(array_sum(array_column($expenses, 'percentage')), 2)
        );

        $budgetCategories = $response->json(
            'data.budget_breakdown.categories'
        );

        // Tanpa Kategori tidak boleh masuk ke anggaran kategori.
        $this->assertCount(2, $budgetCategories);

        $this->assertNotContains(
            'Tanpa Kategori',
            array_column($budgetCategories, 'name')
        );

        $response->assertJsonPath(
            'data.budget_breakdown.has_category_budgets',
            true
        );

        $response->assertJsonPath(
            'data.metrics.most_suitable_budget.name',
            'Makanan'
        );
    }
}
