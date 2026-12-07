<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

class FinanceSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_tables_have_the_expected_columns(): void
    {
        $this->assertTrue(Schema::hasColumns('categories', [
            'id', 'user_id', 'name', 'type', 'is_active', 'created_at', 'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('savings_goals', [
            'id', 'user_id', 'name', 'target_amount', 'deadline', 'status', 'created_at', 'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('transactions', [
            'id', 'user_id', 'category_id', 'savings_goal_id', 'type', 'saving_action',
            'amount', 'transaction_date', 'description', 'notes', 'created_at', 'updated_at',
        ]));

        $this->assertTrue(Schema::hasColumns('budgets', [
            'id',
            'user_id',
            'category_id',
            'scope',
            'name',
            'amount_limit',
            'period_start',
            'period_end',
            'notes',
            'created_at',
            'updated_at',
        ]));

    }

    public function test_records_cannot_reference_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $this->category($owner);

        $this->expectException(QueryException::class);

        $this->transaction($intruder, ['category_id' => $category]);
    }

    public function test_budgets_cannot_reference_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');

        $this->expectException(QueryException::class);

        DB::table('budgets')->insert([
            'user_id' => $intruder,
            'category_id' => $this->category($owner),
            'scope' => 'category',
            'name' => 'Food',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);
    }

    public function test_transaction_type_combinations_are_enforced(): void
    {
        $user = $this->user('user@example.com');

        $incomeCategory = $this->category(
            $user,
            'income',
            'Salary'
        );

        $expenseCategory = $this->category(
            $user,
            'expense',
            'Food'
        );

        $goal = $this->savingsGoal($user);

        // Income tanpa kategori harus ditolak.
        $this->assertRejected(fn () => $this->transaction($user, [
            'type' => 'income',
            'category_id' => null,
        ]));

        // Income dengan kategori diperbolehkan.
        $this->transaction($user, [
            'type' => 'income',
            'category_id' => $incomeCategory,
        ]);

        // Expense tanpa kategori diperbolehkan.
        $this->transaction($user, [
            'type' => 'expense',
            'category_id' => null,
        ]);

        // Expense dengan kategori juga diperbolehkan.
        $this->transaction($user, [
            'type' => 'expense',
            'category_id' => $expenseCategory,
        ]);

        // Saving tanpa action harus ditolak.
        $this->assertRejected(fn () => $this->transaction($user, [
            'type' => 'saving',
            'category_id' => null,
            'savings_goal_id' => $goal,
            'saving_action' => null,
        ]));

        // Saving tanpa goal harus ditolak.
        $this->assertRejected(fn () => $this->transaction($user, [
            'type' => 'saving',
            'category_id' => null,
            'savings_goal_id' => null,
            'saving_action' => 'deposit',
        ]));

        // Saving valid diperbolehkan.
        $this->transaction($user, [
            'category_id' => null,
            'savings_goal_id' => $goal,
            'type' => 'saving',
            'saving_action' => 'deposit',
        ]);

        $this->assertDatabaseCount('transactions', 4);
    }

    public function test_amounts_must_be_greater_than_zero(): void
    {
        $user = $this->user('user@example.com');
        $category = $this->category($user);

        $this->assertRejected(fn () => $this->transaction($user, [
            'category_id' => $category, 'amount' => 0,
        ]));

        $this->assertRejected(fn () => $this->transaction($user, [
            'category_id' => $category, 'amount' => -1,
        ]));

        $this->assertRejected(fn () => DB::table('budgets')->insert([
            'user_id' => $user,
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 0,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]));
    }

    public function test_budget_scope_must_match_category_presence(): void
    {
        $user = $this->user('user@example.com');
        $category = $this->category($user);

        $this->assertRejected(fn () => $this->budget($user, [
            'scope' => 'overall', 'category_id' => $category,
        ]));

        $this->assertRejected(fn () => $this->budget($user, [
            'scope' => 'category', 'category_id' => null,
        ]));

        $this->assertRejected(fn () => $this->budget($user, [
            'scope' => 'category', 'category_id' => $category, 'period_end' => '2026-10-01',
        ]));

        $this->budget($user, ['scope' => 'overall', 'category_id' => null]);

        $this->assertDatabaseCount('budgets', 1);
    }

    public function test_used_categories_goals_and_users_cannot_be_deleted(): void
    {
        $user = $this->user('user@example.com');
        $category = $this->category($user);
        $goal = $this->savingsGoal($user);

        $this->transaction($user, ['category_id' => $category]);
        $this->transaction($user, [
            'category_id' => null, 'savings_goal_id' => $goal,
            'type' => 'saving', 'saving_action' => 'deposit',
        ]);

        $this->assertRejected(fn () => DB::table('categories')->where('id', $category)->delete());
        $this->assertRejected(fn () => DB::table('savings_goals')->where('id', $goal)->delete());
        $this->assertRejected(fn () => DB::table('users')->where('id', $user)->delete());

        $this->assertDatabaseCount('transactions', 2);
    }

    public function test_category_name_is_unique_per_user_and_type(): void
    {
        $user = $this->user('user@example.com');

        $this->category($user, 'expense', 'Food');

        $this->assertRejected(fn () => $this->category($user, 'expense', 'Food'));

        $this->category($user, 'income', 'Food');
        $this->category($this->user('other@example.com'), 'expense', 'Food');

        $this->assertDatabaseCount('categories', 3);
    }

    public function test_updates_cannot_bypass_the_rules(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $this->category($owner);
        $expenseId = $this->transaction($owner, ['category_id' => $category, 'type' => 'expense']);

        $this->assertRejected(fn () => DB::table('transactions')
            ->where('id', $expenseId)->update(['saving_action' => 'deposit']));

        $this->assertRejected(fn () => DB::table('transactions')
            ->where('id', $expenseId)->update(['user_id' => $intruder]));

        $this->assertRejected(fn () => DB::table('transactions')
            ->where('id', $expenseId)->update(['type' => 'transfer']));

        $this->assertDatabaseHas('transactions', [
            'id' => $expenseId, 'user_id' => $owner, 'type' => 'expense', 'saving_action' => null,
        ]);
    }

    #[Group('mysql')]
    public function test_mysql_check_constraints_are_installed(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'CHECK constraints are tested using MySQL.'
            );
        }

        $checks = DB::table('information_schema.table_constraints')
            ->selectRaw('CONSTRAINT_NAME AS constraint_name')
            ->where('constraint_type', 'CHECK')
            ->where('constraint_schema', DB::getDatabaseName())
            ->whereIn('table_name', ['transactions', 'budgets'])
            ->get()
            ->pluck('constraint_name')
            ->all();

        $this->assertEqualsCanonicalizing([
            'transactions_type_combination_check',
            'transactions_amount_positive_check',
            'budgets_scope_category_check',
            'budgets_amount_limit_positive_check',
            'budgets_period_range_check',
        ], $checks);

        // Pastikan CHECK transaksi benar-benar menolak kombinasi yang tidak valid.
        $user = $this->user('mysql-check@example.com');

        $this->assertRejected(fn () => $this->transaction($user, [
            'type' => 'income',
            'category_id' => null,
        ]));

        $this->assertRejected(fn () => $this->transaction($user, [
            'type' => 'expense',
            'category_id' => null,
            'amount' => 0,
        ]));

        // Pastikan CHECK anggaran benar-benar aktif.
        $this->assertRejected(fn () => $this->budget($user, [
            'scope' => 'category',
            'category_id' => null,
        ]));

        $this->assertRejected(fn () => $this->budget($user, [
            'amount_limit' => 0,
        ]));

        $this->assertRejected(fn () => $this->budget($user, [
            'period_start' => '2026-11-30',
            'period_end' => '2026-11-01',
        ]));
    }

    private function user(string $email): int
    {
        return DB::table('users')->insertGetId([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'not-a-real-hash',
        ]);
    }

    private function category(int $userId, string $type = 'expense', string $name = 'Food'): int
    {
        return DB::table('categories')->insertGetId([
            'user_id' => $userId,
            'name' => $name,
            'type' => $type,
        ]);
    }

    private function savingsGoal(int $userId): int
    {
        return DB::table('savings_goals')->insertGetId([
            'user_id' => $userId,
            'name' => 'Emergency',
            'target_amount' => 1000000,
        ]);
    }

    private function transaction(int $userId, array $overrides = []): int
    {
        return DB::table('transactions')->insertGetId($overrides + [
            'user_id' => $userId,
            'type' => 'income',
            'amount' => 50000,
            'transaction_date' => '2026-11-20',
            'description' => 'Test',
        ]);
    }

    private function budget(int $userId, array $overrides = []): int
    {
        return DB::table('budgets')->insertGetId($overrides + [
            'user_id' => $userId,
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 500000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);
    }

    private function assertRejected(callable $callback): void
    {
        try {
            $callback();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected the database to reject the statement.');
    }
}
