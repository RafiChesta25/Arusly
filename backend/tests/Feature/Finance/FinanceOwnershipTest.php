<?php

namespace Tests\Feature\Finance;

use App\Models\Budget;
use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_id_is_not_mass_assignable(): void
    {
        foreach ([new Category, new SavingsGoal, new Transaction, new Budget] as $model) {
            $this->assertFalse($model->isFillable('user_id'), class_basename($model).' exposes user_id');
        }
    }

    public function test_relation_create_sets_the_owner_automatically(): void
    {
        $user = $this->user('owner@example.com');
        $category = $user->categories()->create(['name' => 'Salary', 'type' => 'income']);

        $this->assertSame($user->id, $category->user_id);
        $this->assertTrue($category->user->is($user));
    }

    public function test_user_cannot_create_a_transaction_for_another_user(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $intruder->categories()->create(['name' => 'Salary', 'type' => 'income']);

        // A frontend-supplied user_id is ignored; the relation wins.
        $transaction = $intruder->transactions()->create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'Spoofed',
        ]);

        $this->assertSame($intruder->id, $transaction->user_id);
    }

    public function test_user_cannot_create_a_transaction_without_an_owner(): void
    {
        $owner = $this->user('owner@example.com');
        $category = $owner->categories()->create(['name' => 'Salary', 'type' => 'income']);

        $this->expectException(QueryException::class);

        Transaction::create([
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'No owner',
        ]);
    }

    public function test_user_cannot_update_another_users_transaction(): void
    {
        [$owner, $intruder] = [$this->user('owner@example.com'), $this->user('intruder@example.com')];
        $transaction = $this->income($owner);

        $this->assertSame(0, $intruder->transactions()->whereKey($transaction->id)->update(['description' => 'Hijacked']));

        $this->expectException(ModelNotFoundException::class);

        $intruder->transactions()->findOrFail($transaction->id);
    }

    public function test_user_cannot_delete_another_users_transaction(): void
    {
        [$owner, $intruder] = [$this->user('owner@example.com'), $this->user('intruder@example.com')];
        $transaction = $this->income($owner);

        $this->assertSame(0, $intruder->transactions()->whereKey($transaction->id)->delete());
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id, 'user_id' => $owner->id]);
    }

    public function test_user_cannot_use_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $owner->categories()->create(['name' => 'Salary', 'type' => 'income']);

        $this->expectException(QueryException::class);

        $intruder->transactions()->create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'Foreign category',
        ]);
    }

    public function test_user_cannot_use_another_users_savings_goal(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $goal = $owner->savingsGoals()->create(['name' => 'Emergency', 'target_amount' => 500000]);

        $this->expectException(QueryException::class);

        $intruder->transactions()->create([
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => 'deposit',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'Foreign goal',
        ]);
    }

    public function test_user_cannot_create_a_budget_with_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $owner->categories()->create(['name' => 'Food', 'type' => 'expense']);

        $this->expectException(QueryException::class);

        $intruder->budgets()->create([
            'category_id' => $category->id,
            'scope' => 'category',
            'name' => 'Food',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);
    }

    public function test_user_queries_only_see_their_own_records(): void
    {
        [$owner, $intruder] = [$this->user('owner@example.com'), $this->user('intruder@example.com')];
        $ownTransaction = $this->income($owner);
        $this->income($intruder);

        $this->assertSame([$ownTransaction->id], $owner->transactions()->pluck('id')->all());
        $this->assertCount(1, $owner->categories);
        $this->assertCount(1, $intruder->categories);
        $this->assertSame(0, $intruder->savingsGoals()->count());
    }

    private function user(string $email): User
    {
        return User::create(['name' => 'User', 'email' => $email, 'password' => 'x']);
    }

    private function income(User $user): Transaction
    {
        $category = $user->categories()->create(['name' => 'Salary', 'type' => 'income']);

        return $user->transactions()->create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'Salary',
        ]);
    }
}
