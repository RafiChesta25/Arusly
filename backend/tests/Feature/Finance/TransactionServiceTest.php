<?php

    namespace Tests\Feature\Finance;

    use App\Models\Budget;
    use App\Models\Category;
    use App\Models\SavingsGoal;
    use App\Models\Transaction;
    use App\Models\User;
    use App\Services\TransactionService;
    use Illuminate\Database\Eloquent\ModelNotFoundException;
    use Illuminate\Foundation\Testing\RefreshDatabase;
    use Illuminate\Validation\ValidationException;
    use Tests\TestCase;

    class TransactionServiceTest extends TestCase
    {
        use RefreshDatabase;

        public function test_income_is_created(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Salary', 'income');

            $transaction = $this->service()->create($user, $this->incomePayload($category));

            $this->assertSame($user->id, $transaction->user_id);
            $this->assertSame('income', $transaction->type);
            $this->assertSame($category->id, $transaction->category_id);
            $this->assertSame(100000, $transaction->amount);
            $this->assertNull($transaction->savings_goal_id);
            $this->assertNull($transaction->saving_action);
        }

        public function test_income_with_expense_category_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');

            $this->assertRejected(fn () => $this->service()->create($user, $this->incomePayload($category)));
        }

        public function test_income_with_another_users_category_is_rejected(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $category = $this->category($owner, 'Salary', 'income');

            $this->assertRejected(fn () => $this->service()->create($intruder, $this->incomePayload($category)));
            $this->assertSame(0, Transaction::query()->count());
        }

        public function test_income_with_inactive_category_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Salary', 'income', false);

            $this->assertRejected(fn () => $this->service()->create($user, $this->incomePayload($category)));
        }

        public function test_expense_is_created(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');

            $transaction = $this->service()->create($user, $this->expensePayload($category, ['amount' => 30000]));

            $this->assertSame('expense', $transaction->type);
            $this->assertSame(30000, $transaction->amount);
            $this->assertSame(-30000, $this->service()->balances($user)['total_balance']);
        }

        public function test_expense_with_income_category_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Salary', 'income');

            $this->assertRejected(fn () => $this->service()->create($user, $this->expensePayload($category)));
        }

        public function test_expense_updates_balance_and_budget_usage(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');
            $budget = $this->budget($user, $category);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->expensePayload($category, ['amount' => 30000]));

            $balances = $this->service()->balances($user);
            $this->assertSame(70000, $balances['total_balance']);
            $this->assertSame(0, $balances['total_savings']);
            $this->assertSame(70000, $balances['available_balance']);
            $this->assertSame(30000, $this->budgetUsage($budget));
        }

        public function test_expense_may_exceed_the_budget_and_make_the_balance_negative(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');
            $budget = $this->budget($user, $category, 10000);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income'), ['amount' => 20000]));
            $transaction = $this->service()->create($user, $this->expensePayload($category, ['amount' => 50000]));

            $this->assertSame('expense', $transaction->type);
            $this->assertSame(-30000, $this->service()->balances($user)['total_balance']);
            $this->assertSame(50000, $this->budgetUsage($budget));
        }

        public function test_deposit_is_created_and_counts_as_savings_not_income(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 40000));

            $this->assertSame('saving', $deposit->type);
            $this->assertSame('deposit', $deposit->saving_action);
            $this->assertNull($deposit->category_id);

            $balances = $this->service()->balances($user);
            $this->assertSame(100000, $balances['total_balance']);
            $this->assertSame(40000, $balances['total_savings']);
            $this->assertSame(60000, $balances['available_balance']);
            $this->assertSame(40000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_deposit_above_available_balance_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));

            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'deposit', 100001)));
            $this->assertSame(0, $user->transactions()->where('type', 'saving')->count());
        }

        public function test_withdrawal_is_created(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $withdrawal = $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 20000));

            $this->assertSame('withdrawal', $withdrawal->saving_action);
            $this->assertSame(30000, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(30000, $this->service()->balances($user)['total_savings']);
            $this->assertSame(70000, $this->service()->balances($user)['available_balance']);
        }

        public function test_withdrawal_above_goal_balance_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 50001)));
            $this->assertSame(50000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_saving_with_another_users_goal_is_rejected(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $goal = $this->goal($owner);

            $this->assertRejected(fn () => $this->service()->create($intruder, $this->savingPayload($goal, 'deposit', 10000)));
            $this->assertSame(0, Transaction::query()->count());
        }

        public function test_archived_goal_rejects_new_transactions(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user, 'archived');

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));

            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'deposit', 10000)));
            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 10000)));
        }

        public function test_paused_goal_accepts_withdrawals_but_rejects_deposits(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $goal->update(['status' => 'paused']);

            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'deposit', 10000)));

            $withdrawal = $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 20000));
            $this->assertSame('withdrawal', $withdrawal->saving_action);
            $this->assertSame(30000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_saving_without_action_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));

            $this->assertRejected(fn () => $this->service()->create($user, $this->savingPayload($goal, 'deposit', 10000, ['saving_action' => null])));
        }

        public function test_update_amount_changes_calculations(): void
        {
            $user = $this->user('owner@example.com');
            $expenseCategory = $this->category($user, 'Food', 'expense');

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $expense = $this->service()->create($user, $this->expensePayload($expenseCategory, ['amount' => 30000]));

            $updated = $this->service()->update($user, $expense->id, $this->expensePayload($expenseCategory, ['amount' => 50000]));

            $this->assertSame(50000, $updated->amount);
            $this->assertSame(50000, $this->service()->balances($user)['total_balance']);
        }

        public function test_update_category_moves_the_expense_aggregation(): void
        {
            $user = $this->user('owner@example.com');
            $food = $this->category($user, 'Food', 'expense');
            $transport = $this->category($user, 'Transport', 'expense');

            $expense = $this->service()->create($user, $this->expensePayload($food, ['amount' => 25000]));
            $this->service()->update($user, $expense->id, $this->expensePayload($transport, ['amount' => 25000]));

            $this->assertSame(0, $this->categoryTotal($user, $food));
            $this->assertSame(25000, $this->categoryTotal($user, $transport));
        }

        public function test_historical_transaction_can_still_be_edited_after_its_category_is_deactivated(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');
            $expense = $this->service()->create($user, $this->expensePayload($category, ['amount' => 30000]));

            $category->update(['is_active' => false]);

            $updated = $this->service()->update($user, $expense->id, $this->expensePayload($category, [
                'amount' => 45000,
                'description' => 'Groceries corrected',
            ]));

            $this->assertSame(45000, $updated->fresh()->amount);
            $this->assertSame('Groceries corrected', $updated->fresh()->description);
            $this->assertSame($category->id, $updated->fresh()->category_id);
            $this->assertSame(-45000, $this->service()->balances($user)['total_balance']);
        }

        public function test_update_cannot_switch_to_an_inactive_category(): void
        {
            $user = $this->user('owner@example.com');
            $food = $this->category($user, 'Food', 'expense');
            $transport = $this->category($user, 'Transport', 'expense', false);
            $expense = $this->service()->create($user, $this->expensePayload($food));

            $this->assertRejected(fn () => $this->service()->update($user, $expense->id, $this->expensePayload($transport)));

            $this->assertSame($food->id, $expense->fresh()->category_id);
        }

        public function test_historical_inactive_category_cannot_be_reused_for_another_transaction_type(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');
            $expense = $this->service()->create($user, $this->expensePayload($category));

            $category->update(['is_active' => false]);

            $this->assertRejected(fn () => $this->service()->update($user, $expense->id, [
                'type' => 'income',
                'category_id' => $category->id,
                'amount' => 30000,
                'transaction_date' => '2026-11-20',
                'description' => 'Groceries',
            ]));

            $this->assertSame('expense', $expense->fresh()->type);
        }

        public function test_final_balance_after_income_expense_deposit_and_withdrawal(): void
        {
            $user = $this->user('owner@example.com');
            $income = $this->category($user, 'Salary', 'income');
            $expenseCategory = $this->category($user, 'Food', 'expense');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($income, ['amount' => 100000]));
            $this->service()->create($user, $this->expensePayload($expenseCategory, ['amount' => 30000]));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 40000));
            $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 10000));

            $balances = $this->service()->balances($user);

            $this->assertSame(70000, $balances['total_balance']);
            $this->assertSame(30000, $balances['total_savings']);
            $this->assertSame(40000, $balances['available_balance']);
            $this->assertSame(30000, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(4, $user->transactions()->count());
        }

        public function test_update_reducing_a_deposit_cannot_under_fund_the_same_goal(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 40000));

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 20000)));

            $this->assertSame(50000, $deposit->fresh()->amount);
            $this->assertSame(10000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_archived_goal_allows_correcting_a_historical_deposit_description(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $goal->update(['status' => 'archived']);

            $updated = $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 50000, [
                'description' => 'Emergency fund corrected',
            ]));

            $this->assertSame('Emergency fund corrected', $updated->fresh()->description);
            $this->assertSame('deposit', $updated->fresh()->saving_action);
            $this->assertSame(50000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_archived_goal_allows_correcting_notes_and_date_of_a_historical_deposit(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $goal->update(['status' => 'archived']);

            $updated = $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 50000, [
                'notes' => 'Receipt checked',
                'transaction_date' => '2026-11-21',
            ]));

            $this->assertSame('Receipt checked', $updated->fresh()->notes);
            $this->assertSame('2026-11-21', $updated->fresh()->transaction_date->toDateString());
        }

        public function test_archived_goal_allows_correcting_a_historical_deposit_amount_within_balance(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $goal->update(['status' => 'archived']);

            $updated = $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 60000));

            $this->assertSame(60000, $updated->fresh()->amount);
            $this->assertSame(60000, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(40000, $this->service()->balances($user)['available_balance']);
        }

        public function test_archived_goal_allows_correcting_a_historical_withdrawal_amount_within_balance(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $withdrawal = $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 20000));

            $goal->update(['status' => 'archived']);

            $updated = $this->service()->update($user, $withdrawal->id, $this->savingPayload($goal, 'withdrawal', 30000));

            $balances = $this->service()->balances($user);

            $this->assertSame(30000, $updated->fresh()->amount);
            $this->assertSame(20000, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(100000, $balances['total_balance']);
            $this->assertSame(20000, $balances['total_savings']);
            $this->assertSame(80000, $balances['available_balance']);
        }

        public function test_archived_goal_rejects_a_correction_that_makes_the_goal_negative(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 40000));

            $goal->update(['status' => 'archived']);

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 20000)));

            $this->assertSame(50000, $deposit->fresh()->amount);
            $this->assertSame(10000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_archived_goal_transaction_cannot_move_to_another_goal(): void
        {
            $user = $this->user('owner@example.com');
            $archived = $this->goal($user);
            $other = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($archived, 'deposit', 50000));

            $archived->update(['status' => 'archived']);

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($other, 'deposit', 50000)));

            $this->assertSame($archived->id, $deposit->fresh()->savings_goal_id);
            $this->assertSame(50000, $this->service()->goalBalance($user, $archived->id));
            $this->assertSame(0, $this->service()->goalBalance($user, $other->id));
        }

        public function test_archived_goal_transaction_cannot_change_saving_action(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $goal->update(['status' => 'archived']);

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'withdrawal', 10000)));

            $this->assertSame('deposit', $deposit->fresh()->saving_action);
            $this->assertSame(50000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_archived_goal_transaction_cannot_become_income_or_expense(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $income = $this->category($user, 'Salary', 'income');
            $this->service()->create($user, $this->incomePayload($income));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));

            $goal->update(['status' => 'archived']);

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->incomePayload($income, ['amount' => 50000])));

            $this->assertSame('saving', $deposit->fresh()->type);
            $this->assertSame($goal->id, $deposit->fresh()->savings_goal_id);
        }

        public function test_goal_balance_of_an_owned_goal_without_transactions_is_zero(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->assertSame(0, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_goal_balance_of_an_owned_goal_sums_its_transactions(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);
            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 20000));

            $this->assertSame(30000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_goal_balance_of_a_missing_goal_is_not_found(): void
        {
            $user = $this->user('owner@example.com');

            $this->assertNotFound(fn () => $this->service()->goalBalance($user, 999999));
        }

        public function test_goal_balance_of_another_users_goal_is_not_found(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $goal = $this->goal($owner);
            $this->service()->create($owner, $this->incomePayload($this->category($owner, 'Salary', 'income')));
            $this->service()->create($owner, $this->savingPayload($goal, 'deposit', 50000));

            $this->assertNotFound(fn () => $this->service()->goalBalance($intruder, $goal->id));
        }

        public function test_update_deposit_still_checks_available_balance(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 40000));

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($goal, 'deposit', 120000)));
            $this->assertSame(40000, $deposit->fresh()->amount);
        }

        public function test_update_withdrawal_cannot_make_the_goal_negative(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $withdrawal = $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 30000));

            $this->assertRejected(fn () => $this->service()->update($user, $withdrawal->id, $this->savingPayload($goal, 'withdrawal', 60000)));

            $updated = $this->service()->update($user, $withdrawal->id, $this->savingPayload($goal, 'withdrawal', 40000));
            $this->assertSame(40000, $updated->amount);
            $this->assertSame(10000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_update_moving_a_deposit_away_cannot_under_fund_the_old_goal(): void
        {
            $user = $this->user('owner@example.com');
            $first = $this->goal($user);
            $second = $this->goal($user);
            $income = $this->category($user, 'Salary', 'income');

            $this->service()->create($user, $this->incomePayload($income));
            $deposit = $this->service()->create($user, $this->savingPayload($first, 'deposit', 50000));
            $this->service()->create($user, $this->savingPayload($first, 'withdrawal', 40000));

            $this->assertRejected(fn () => $this->service()->update($user, $deposit->id, $this->savingPayload($second, 'deposit', 50000)));
            $this->assertSame(10000, $this->service()->goalBalance($user, $first->id));
        }

        public function test_delete_deposit_without_withdrawals_succeeds(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 40000));

            $this->service()->delete($user, $deposit->id);

            $this->assertNull($deposit->fresh());
            $this->assertSame(0, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(0, $this->service()->balances($user)['total_savings']);
            $this->assertSame(100000, $this->service()->balances($user)['available_balance']);
        }

        public function test_delete_withdrawal_restores_goal_balance(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $withdrawal = $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 20000));

            $this->service()->delete($user, $withdrawal->id);

            $this->assertNull($withdrawal->fresh());
            $this->assertSame(50000, $this->service()->goalBalance($user, $goal->id));
            $this->assertSame(50000, $this->service()->balances($user)['total_savings']);
            $this->assertSame(50000, $this->service()->balances($user)['available_balance']);
        }

        public function test_transaction_date_must_use_iso_format(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Salary', 'income');

            $valid = $this->service()->create($user, $this->incomePayload($category, ['transaction_date' => '2026-11-20']));
            $this->assertSame('2026-11-20', $valid->transaction_date->toDateString());

            $this->assertRejected(fn () => $this->service()->create($user, $this->incomePayload($category, ['transaction_date' => '20-11-2026'])));
            $this->assertRejected(fn () => $this->service()->create($user, $this->incomePayload($category, ['transaction_date' => '2026-02-30'])));
        }

        public function test_amount_above_the_safe_limit_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Salary', 'income');

            $this->assertRejected(fn () => $this->service()->create($user, $this->incomePayload($category, ['amount' => 1_000_000_000_001])));

            $transaction = $this->service()->create($user, $this->incomePayload($category, ['amount' => 1_000_000_000_000]));
            $this->assertSame(1_000_000_000_000, $transaction->amount);
        }

        public function test_another_user_cannot_update_a_transaction(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $category = $this->category($owner, 'Salary', 'income');
            $transaction = $this->service()->create($owner, $this->incomePayload($category));

            $this->assertNotFound(fn () => $this->service()->update($intruder, $transaction->id, $this->incomePayload($category, ['amount' => 999])));

            $this->assertSame(100000, $transaction->fresh()->amount);
            $this->assertSame($owner->id, $transaction->fresh()->user_id);
        }

        public function test_delete_expense_updates_balance_and_budget_usage(): void
        {
            $user = $this->user('owner@example.com');
            $category = $this->category($user, 'Food', 'expense');
            $budget = $this->budget($user, $category);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $expense = $this->service()->create($user, $this->expensePayload($category, ['amount' => 30000]));

            $this->service()->delete($user, $expense->id);

            $this->assertSame(100000, $this->service()->balances($user)['total_balance']);
            $this->assertSame(0, $this->budgetUsage($budget));
            $this->assertNull($expense->fresh());
        }

        public function test_delete_deposit_that_would_make_the_goal_negative_is_rejected(): void
        {
            $user = $this->user('owner@example.com');
            $goal = $this->goal($user);

            $this->service()->create($user, $this->incomePayload($this->category($user, 'Salary', 'income')));
            $deposit = $this->service()->create($user, $this->savingPayload($goal, 'deposit', 50000));
            $this->service()->create($user, $this->savingPayload($goal, 'withdrawal', 30000));

            $this->assertRejected(fn () => $this->service()->delete($user, $deposit->id));

            $this->assertNotNull($deposit->fresh());
            $this->assertSame(20000, $this->service()->goalBalance($user, $goal->id));
        }

        public function test_another_user_cannot_delete_a_transaction(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $transaction = $this->service()->create($owner, $this->incomePayload($this->category($owner, 'Salary', 'income')));

            $this->assertNotFound(fn () => $this->service()->delete($intruder, $transaction->id));

            $this->assertNotNull($transaction->fresh());
        }

        public function test_payload_user_id_cannot_spoof_ownership(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $category = $this->category($intruder, 'Salary', 'income');

            $transaction = $this->service()->create($intruder, $this->incomePayload($category, ['user_id' => $owner->id]));
            $this->assertSame($intruder->id, $transaction->user_id);

            $this->service()->update($intruder, $transaction->id, $this->incomePayload($category, ['user_id' => $owner->id, 'amount' => 500]));
            $this->assertSame($intruder->id, $transaction->fresh()->user_id);
        }

        public function test_categories_and_goals_of_another_user_cannot_be_used(): void
        {
            $owner = $this->user('owner@example.com');
            $intruder = $this->user('intruder@example.com');
            $incomeCategory = $this->category($owner, 'Salary', 'income');
            $expenseCategory = $this->category($owner, 'Food', 'expense');
            $goal = $this->goal($owner);

            $this->assertRejected(fn () => $this->service()->create($intruder, $this->incomePayload($incomeCategory)));
            $this->assertRejected(fn () => $this->service()->create($intruder, $this->expensePayload($expenseCategory)));
            $this->assertRejected(fn () => $this->service()->create($intruder, $this->savingPayload($goal, 'deposit', 1000)));

            $this->assertSame(0, Transaction::query()->count());
        }

        private function service(): TransactionService
        {
            return app(TransactionService::class);
        }

        private function user(string $email): User
        {
            return User::create(['name' => 'User', 'email' => $email, 'password' => 'x']);
        }

        private function category(User $user, string $name, string $type, bool $active = true): Category
        {
            return $user->categories()->create(['name' => $name, 'type' => $type, 'is_active' => $active]);
        }

        private function goal(User $user, string $status = 'active'): SavingsGoal
        {
            return $user->savingsGoals()->create([
                'name' => 'Emergency',
                'target_amount' => 500000,
                'status' => $status,
            ]);
        }

        private function budget(User $user, Category $category, int $limit = 100000): Budget
        {
            return $user->budgets()->create([
                'category_id' => $category->id,
                'scope' => 'category',
                'name' => 'November',
                'amount_limit' => $limit,
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
            ]);
        }

        private function incomePayload(Category $category, array $overrides = []): array
        {
            return $overrides + [
                'type' => 'income',
                'category_id' => $category->id,
                'amount' => 100000,
                'transaction_date' => '2026-11-20',
                'description' => 'Salary',
            ];
        }

        private function expensePayload(Category $category, array $overrides = []): array
        {
            return $overrides + [
                'type' => 'expense',
                'category_id' => $category->id,
                'amount' => 30000,
                'transaction_date' => '2026-11-20',
                'description' => 'Groceries',
            ];
        }

        private function savingPayload(SavingsGoal $goal, string $action, int $amount, array $overrides = []): array
        {
            return $overrides + [
                'type' => 'saving',
                'savings_goal_id' => $goal->id,
                'saving_action' => $action,
                'amount' => $amount,
                'transaction_date' => '2026-11-20',
                'description' => 'Savings',
            ];
        }

        private function categoryTotal(User $user, Category $category): int
        {
            return (int) $user->transactions()
                ->where('type', 'expense')
                ->where('category_id', $category->id)
                ->sum('amount');
        }

        private function budgetUsage(Budget $budget): int
        {
            return (int) Transaction::query()
                ->where('user_id', $budget->user_id)
                ->where('type', 'expense')
                ->where('category_id', $budget->category_id)
                ->whereBetween('transaction_date', [
                    $budget->period_start->toDateString(),
                    $budget->period_end->toDateString(),
                ])
                ->sum('amount');
        }

        private function assertRejected(callable $callback): void
        {
            try {
                $callback();
            } catch (ValidationException) {
                $this->addToAssertionCount(1);

                return;
            }

            $this->fail('Expected a validation error.');
        }

        private function assertNotFound(callable $callback): void
        {
            try {
                $callback();
            } catch (ModelNotFoundException) {
                $this->addToAssertionCount(1);

                return;
            }

            $this->fail('Expected a not found error.');
        }
    }
