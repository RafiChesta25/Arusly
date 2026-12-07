<?php

namespace Tests\Feature\Finance;

use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BudgetApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_budget_endpoints(): void
    {
        $this->getJson('/api/budgets')->assertUnauthorized();
        $this->getJson('/api/budgets/1')->assertUnauthorized();
        $this->postJson('/api/budgets', $this->payload())->assertUnauthorized();
        $this->putJson('/api/budgets/1', $this->payload())->assertUnauthorized();
    }

    public function test_index_only_returns_authenticated_users_budgets(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $budget = $this->createBudget($owner);

        $this->createBudget($other, ['name' => 'Other budget']);

        $this->actingAs($owner)
            ->getJson('/api/budgets?scope=overall&per_page=10')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $budget->id)
            ->assertJsonPath('data.0.name', 'Monthly');
    }

    public function test_user_can_view_their_own_budget(): void
    {
        $user = $this->user();
        $budget = $this->createBudget($user);

        $this->actingAs($user)
            ->getJson("/api/budgets/{$budget->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $budget->id)
            ->assertJsonPath('data.scope', 'overall')
            ->assertJsonPath('data.amount_limit', 100000);
    }

    public function test_user_cannot_view_another_users_budget(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $budget = $this->createBudget($owner);

        $this->actingAs($other)
            ->getJson("/api/budgets/{$budget->id}")
            ->assertNotFound();
    }

    public function test_user_can_create_an_overall_budget(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/budgets', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.scope', 'overall')
            ->assertJsonPath('data.category_id', null)
            ->assertJsonPath('data.amount_limit', 100000);

        $this->assertDatabaseHas('budgets', [
            'user_id' => $user->id,
            'scope' => 'overall',
            'name' => 'Monthly',
        ]);
    }

    public function test_user_can_create_a_category_budget(): void
    {
        $user = $this->user();
        $category = $this->category($user);

        $this->actingAs($user)
            ->postJson('/api/budgets', $this->payload([
                'scope' => 'category',
                'category_id' => $category->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.scope', 'category')
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.category.name', 'Food');
    }

    public function test_user_cannot_create_budget_using_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $category = $this->category($owner);

        $this->actingAs($other)
            ->postJson('/api/budgets', $this->payload([
                'scope' => 'category',
                'category_id' => $category->id,
            ]))
            ->assertUnprocessable();

        $this->assertDatabaseMissing('budgets', [
            'user_id' => $other->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_user_cannot_create_overlapping_budget(): void
    {
        $user = $this->user();

        $this->createBudget($user);

        $this->actingAs($user)
            ->postJson('/api/budgets', $this->payload([
                'period_start' => '2026-11-15',
                'period_end' => '2026-12-15',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('period_start');

        $this->assertDatabaseCount('budgets', 1);
    }

    public function test_user_id_from_request_cannot_change_budget_ownership(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $this->actingAs($owner)
            ->postJson('/api/budgets', $this->payload([
                'user_id' => $other->id,
            ]))
            ->assertCreated();

        $this->assertDatabaseHas('budgets', [
            'user_id' => $owner->id,
            'scope' => 'overall',
        ]);

        $this->assertDatabaseMissing('budgets', [
            'user_id' => $other->id,
        ]);
    }

    public function test_user_can_update_their_own_budget(): void
    {
        $user = $this->user();
        $budget = $this->createBudget($user);

        $this->actingAs($user)
            ->putJson("/api/budgets/{$budget->id}", $this->payload([
                'name' => 'Updated Monthly',
                'amount_limit' => 150000,
            ]))
            ->assertOk()
            ->assertJsonPath('data.id', $budget->id)
            ->assertJsonPath('data.name', 'Updated Monthly')
            ->assertJsonPath('data.amount_limit', 150000);

        $this->assertDatabaseHas('budgets', [
            'id' => $budget->id,
            'user_id' => $user->id,
            'name' => 'Updated Monthly',
            'amount_limit' => 150000,
        ]);
    }

    public function test_user_cannot_update_another_users_budget(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $budget = $this->createBudget($owner);

        $this->actingAs($other)
            ->putJson("/api/budgets/{$budget->id}", $this->payload([
                'name' => 'Hijacked',
            ]))
            ->assertNotFound();

        $this->assertDatabaseHas('budgets', [
            'id' => $budget->id,
            'user_id' => $owner->id,
            'name' => 'Monthly',
        ]);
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
        string $name = 'Food',
        string $type = 'expense'
    ): Category {
        $category = $user->categories()->create([
            'name' => $name,
            'type' => $type,
        ]);

        $category->update(['is_active' => true]);

        return $category;
    }

    private function createTransaction(
        User $user,
        Category $category,
        string $type,
        int $amount,
        string $date
    ): Transaction {
        return app(TransactionService::class)->create($user, [
            'type' => $type,
            'category_id' => $category->id,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Test transaction',
        ]);
    }

    private function createBudget(
        User $user,
        array $overrides = []
    ): Budget {
        return app(BudgetService::class)->create(
            $user,
            $this->payload($overrides)
        );
    }

    // TAMBAHKAN DI SINI
    private function createUncategorizedExpense(
        User $user,
        int $amount,
        string $date
    ): Transaction {
        return app(TransactionService::class)->create($user, [
            'type' => 'expense',
            'category_id' => null,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Uncategorized expense',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ], $overrides);
    }

    public function test_overall_budget_usage_counts_all_expenses_in_its_period(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.com');

        $today = now('Asia/Jakarta')->startOfDay();
        $periodStart = $today->copy()->startOfMonth()->toDateString();
        $periodEnd = $today->copy()->endOfMonth()->toDateString();
        $outsidePeriod = $today->copy()->startOfMonth()->subDay()->toDateString();

        $food = $this->category($user, 'Food');
        $transport = $this->category($user, 'Transport');
        $salary = $this->category($user, 'Salary', 'income');
        $otherFood = $this->category($other, 'Food');

        // Pengeluaran pada awal periode.
        $this->createTransaction(
            $user,
            $food,
            'expense',
            30000,
            $periodStart
        );

        // Pengeluaran pada hari ini.
        $this->createTransaction(
            $user,
            $transport,
            'expense',
            20000,
            $today->toDateString()
        );

        // Pengeluaran sebelum periode anggaran.
        $this->createTransaction(
            $user,
            $food,
            'expense',
            90000,
            $outsidePeriod
        );

        // Pemasukan tidak boleh dihitung.
        $this->createTransaction(
            $user,
            $salary,
            'income',
            100000,
            $today->toDateString()
        );

        // Transaksi pengguna lain tidak boleh dihitung.
        $this->createTransaction(
            $other,
            $otherFood,
            'expense',
            70000,
            $today->toDateString()
        );

        $budget = $this->createBudget($user, [
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
        ]);

        $this->actingAs($user)
            ->getJson('/api/budgets')
            ->assertOk()
            ->assertJsonPath('data.0.id', $budget->id)
            ->assertJsonPath('data.0.spent_amount', '50000')
            ->assertJsonPath('data.0.remaining_amount', '50000')
            ->assertJsonPath('data.0.usage_percentage', 50)
            ->assertJsonPath('data.0.transaction_count', 2);
    }

    public function test_expense_on_period_end_is_counted_in_budget_usage(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->createTransaction(
            $user,
            $food,
            'expense',
            15000,
            '2026-11-30'
        );

        $budget = $this->createBudget($user, [
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);

        $this->actingAs($user)
            ->getJson("/api/budgets/{$budget->id}")
            ->assertOk()
            ->assertJsonPath('data.spent_amount', '15000')
            ->assertJsonPath('data.transaction_count', 1);
    }

    public function test_category_budget_usage_only_counts_its_own_category(): void
    {
        $user = $this->user();

        $food = $this->category($user, 'Food');
        $transport = $this->category($user, 'Transport');

        $this->createTransaction(
            $user,
            $food,
            'expense',
            30000,
            '2026-11-05'
        );

        $this->createTransaction(
            $user,
            $food,
            'expense',
            20000,
            '2026-11-20'
        );

        // Different category must not be counted.
        $this->createTransaction(
            $user,
            $transport,
            'expense',
            80000,
            '2026-11-15'
        );

        $budget = $this->createBudget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'name' => 'Food Budget',
        ]);

        $this->actingAs($user)
            ->getJson("/api/budgets/{$budget->id}")
            ->assertOk()
            ->assertJsonPath('data.spent_amount', '50000')
            ->assertJsonPath('data.remaining_amount', '50000')
            ->assertJsonPath('data.usage_percentage', 50)
            ->assertJsonPath('data.transaction_count', 2);
    }

    public function test_budget_usage_can_exceed_one_hundred_percent(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->createTransaction(
            $user,
            $food,
            'expense',
            75000,
            '2026-11-15'
        );

        $budget = $this->createBudget($user, [
            'amount_limit' => 50000,
        ]);

        $this->actingAs($user)
            ->getJson("/api/budgets/{$budget->id}")
            ->assertOk()
            ->assertJsonPath('data.spent_amount', '75000')
            ->assertJsonPath('data.remaining_amount', '-25000')
            ->assertJsonPath('data.usage_percentage', 150);
    }

    public function test_uncategorized_expense_is_counted_in_overall_budget_only(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $overallBudget = $this->createBudget($user, [
            'name' => 'Overall November',
            'amount_limit' => 100000,
        ]);

        $categoryBudget = $this->createBudget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'name' => 'Food November',
            'amount_limit' => 50000,
        ]);

        // Pengeluaran dengan kategori.
        $this->createTransaction(
            $user,
            $food,
            'expense',
            20000,
            '2026-11-24'
        );

        // Pengeluaran tanpa kategori.
        $this->createUncategorizedExpense(
            $user,
            30000,
            '2026-11-25'
        );

        // Overall menghitung kedua pengeluaran.
        $this->actingAs($user)
            ->getJson("/api/budgets/{$overallBudget->id}")
            ->assertOk()
            ->assertJsonPath('data.spent_amount', '50000')
            ->assertJsonPath('data.remaining_amount', '50000')
            ->assertJsonPath('data.usage_percentage', 50)
            ->assertJsonPath('data.transaction_count', 2);

        // Category hanya menghitung pengeluaran kategori Food.
        $this->getJson("/api/budgets/{$categoryBudget->id}")
            ->assertOk()
            ->assertJsonPath('data.spent_amount', '20000')
            ->assertJsonPath('data.remaining_amount', '30000')
            ->assertJsonPath('data.usage_percentage', 40)
            ->assertJsonPath('data.transaction_count', 1);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'category_id' => null,
            'type' => 'expense',
            'amount' => 30000,
        ]);
    }

    public function test_user_can_soft_delete_budget(): void
    {
        $user = $this->user();
        $budget = $this->createBudget($user, [
            'name' => 'To Delete',
        ]);

        $this->actingAs($user)
            ->deleteJson("/api/budgets/{$budget->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('budgets', [
            'id' => $budget->id,
        ]);

        // Does not appear in index
        $this->getJson('/api/budgets')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Does not appear in overview
        $this->getJson('/api/budgets/overview')
            ->assertOk()
            ->assertJsonPath('data.period_groups', []);
    }

    public function test_deleted_budget_does_not_block_new_overlapping_budget(): void
    {
        $user = $this->user();
        $budget = $this->createBudget($user, [
            'name' => 'Old Budget',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);

        // Soft delete old budget
        $this->actingAs($user)
            ->deleteJson("/api/budgets/{$budget->id}")
            ->assertNoContent();

        // Create new budget for same period and scope should succeed
        $this->postJson('/api/budgets', $this->payload([
            'name' => 'New Budget',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]))->assertCreated();
    }

    public function test_user_cannot_delete_another_users_budget(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $budget = $this->createBudget($owner);

        $this->actingAs($other)
            ->deleteJson("/api/budgets/{$budget->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('budgets', [
            'id' => $budget->id,
            'deleted_at' => null,
        ]);
    }
}
