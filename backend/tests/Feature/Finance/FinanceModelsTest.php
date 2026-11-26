<?php

namespace Tests\Feature\Finance;

use App\Models\Budget;
use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FinanceModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_has_many_finance_records(): void
    {
        [$user, $category, $goal, $transaction, $saving, $budget] = $this->seedFinance();

        $this->assertTrue($user->categories->contains($category));
        $this->assertTrue($user->savingsGoals->contains($goal));
        $this->assertTrue($user->budgets->contains($budget));
        $this->assertEqualsCanonicalizing(
            [$transaction->id, $saving->id],
            $user->transactions->pluck('id')->all()
        );
    }

    public function test_finance_models_belong_to_their_owner_and_targets(): void
    {
        [$user, $category, $goal, $transaction, $saving, $budget] = $this->seedFinance();

        $this->assertTrue($category->user->is($user));
        $this->assertTrue($goal->user->is($user));
        $this->assertTrue($transaction->user->is($user));
        $this->assertTrue($budget->user->is($user));

        $this->assertTrue($transaction->category->is($category));
        $this->assertTrue($saving->savingsGoal->is($goal));
        $this->assertTrue($budget->category->is($category));

        $this->assertTrue($category->transactions->contains($transaction));
        $this->assertTrue($category->budgets->contains($budget));
        $this->assertTrue($goal->transactions->contains($saving));
    }

    public function test_finance_models_cast_amounts_and_dates(): void
    {
        [, $category, $goal, $transaction, $saving, $budget] = $this->seedFinance();

        $this->assertSame(50000, $transaction->amount);
        $this->assertSame(500000, $goal->target_amount);
        $this->assertSame(200000, $budget->amount_limit);

        $this->assertInstanceOf(Carbon::class, $transaction->transaction_date);
        $this->assertInstanceOf(Carbon::class, $goal->deadline);
        $this->assertInstanceOf(Carbon::class, $budget->period_start);
        $this->assertInstanceOf(Carbon::class, $budget->period_end);

        $this->assertTrue($category->refresh()->is_active);
        $this->assertSame('deposit', $saving->saving_action);
        $this->assertSame('active', $goal->refresh()->status);
    }

    /**
     * @return array{0: User, 1: Category, 2: SavingsGoal, 3: Transaction, 4: Transaction, 5: Budget}
     */
    private function seedFinance(): array
    {
        $user = User::create(['name' => 'Owner', 'email' => 'owner@example.com', 'password' => 'x']);

        $category = $user->categories()->create([
            'name' => 'Salary',
            'type' => 'income',
        ]);

        $goal = $user->savingsGoals()->create([
            'name' => 'Emergency',
            'target_amount' => 500000,
            'deadline' => '2027-01-31',
        ]);

        $transaction = $user->transactions()->create([
            'category_id' => $category->id,
            'type' => 'income',
            'amount' => 50000,
            'transaction_date' => '2026-11-20',
            'description' => 'Salary',
        ]);

        $saving = $user->transactions()->create([
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => 'deposit',
            'amount' => 10000,
            'transaction_date' => '2026-11-20',
            'description' => 'Top up',
        ]);

        $budget = $user->budgets()->create([
            'category_id' => $category->id,
            'scope' => 'category',
            'name' => 'November',
            'amount_limit' => 200000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ]);

        return [$user, $category, $goal, $transaction, $saving, $budget];
    }
}
