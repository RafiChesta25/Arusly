<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_matches_description(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan siang', $category);
        $this->add($user, 'expense', 30000, '2026-11-11', 'Bensin motor', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=Makan')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Makan siang');
    }

    public function test_search_matches_partial_word(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan siang', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=mak')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_search_is_case_insensitive(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan Siang', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=MAKAN')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_search_matches_category_name_and_notes(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Transport', 'expense');

        $transaction = $this->add(
            $user,
            'expense',
            25000,
            '2026-11-10',
            'Isi bensin',
            $category
        );
        $transaction->update(['notes' => 'Perjalanan kantor']);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=transp')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=kantor')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_filter_by_income_type(): void
    {
        $user = $this->user();
        $this->seedAllTypes($user);

        $this->actingAs($user)
            ->getJson('/api/transactions?type=income')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'income');
    }

    public function test_filter_by_expense_type(): void
    {
        $user = $this->user();
        $this->seedAllTypes($user);

        $this->actingAs($user)
            ->getJson('/api/transactions?type=expense')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'expense');
    }

    public function test_filter_by_saving_type(): void
    {
        $user = $this->user();
        $this->seedAllTypes($user);

        $this->actingAs($user)
            ->getJson('/api/transactions?type=saving')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.type', 'saving');
    }

    public function test_filter_by_category(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan', $food);
        $this->add($user, 'expense', 25000, '2026-11-11', 'Bensin', $transport);

        $this->actingAs($user)
            ->getJson("/api/transactions?category_id={$food->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Makan');
    }

    public function test_filter_by_inactive_category_still_works(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan', $food);
        $food->update(['is_active' => false]);

        $this->actingAs($user)
            ->getJson("/api/transactions?category_id={$food->id}")
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_filter_by_savings_goal(): void
    {
        $user = $this->user();
        $holiday = $this->goal($user);
        $laptop = $user->savingsGoals()->create([
            'name' => 'Laptop',
            'target_amount' => 5000000,
            'status' => 'active',
        ]);
        $salary = $this->category($user, 'Salary', 'income');

        $this->add($user, 'income', 200000, '2026-11-01', 'Gaji', $salary);
        $this->add($user, 'saving', 50000, '2026-11-10', 'Setor liburan', null, $holiday, 'deposit');
        $this->add($user, 'saving', 70000, '2026-11-11', 'Setor laptop', null, $laptop, 'deposit');

        $this->actingAs($user)
            ->getJson("/api/transactions?savings_goal_id={$holiday->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Setor liburan')
            ->assertJsonPath('data.0.savings_goal.id', $holiday->id);
    }

    public function test_filter_by_another_users_savings_goal_is_rejected(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');
        $otherGoal = $this->goal($other);

        $this->actingAs($owner)
            ->getJson("/api/transactions?savings_goal_id={$otherGoal->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('savings_goal_id');
    }

    public function test_filter_by_invalid_savings_goal_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/transactions?savings_goal_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors('savings_goal_id');
    }

    public function test_filter_by_date_range(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 10000, '2026-11-01', 'Awal', $category);
        $this->add($user, 'expense', 20000, '2026-11-15', 'Tengah', $category);
        $this->add($user, 'expense', 30000, '2026-11-30', 'Akhir', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?date_from=2026-11-10&date_to=2026-11-20')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Tengah');
    }

    public function test_filter_by_amount_range(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 10000, '2026-11-10', 'Kecil', $category);
        $this->add($user, 'expense', 50000, '2026-11-11', 'Sedang', $category);
        $this->add($user, 'expense', 100000, '2026-11-12', 'Besar', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?amount_min=20000')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->actingAs($user)
            ->getJson('/api/transactions?amount_max=20000')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($user)
            ->getJson('/api/transactions?amount_min=20000&amount_max=60000')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Sedang');
    }

    public function test_combined_search_and_filters(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');

        $this->add($user, 'expense', 30000, '2026-11-15', 'Kopi pagi', $food);
        $this->add($user, 'expense', 30000, '2026-11-25', 'Kopi malam', $food);
        $this->add($user, 'expense', 30000, '2026-11-15', 'Kopi bensin', $transport);
        $this->add($user, 'income', 30000, '2026-11-15', 'Kopi bonus', $this->category($user, 'Bonus', 'income'));

        $this->actingAs($user)
            ->getJson(
                "/api/transactions?search=kopi&type=expense&category_id={$food->id}"
                .'&date_from=2026-11-10&date_to=2026-11-20'
                .'&amount_min=25000&amount_max=35000'
            )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.description', 'Kopi pagi');
    }

    public function test_pagination_counts_filtered_results(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        for ($index = 1; $index <= 5; $index++) {
            $this->add($user, 'expense', 10000, '2026-11-1'.$index, 'Kopi '.$index, $category);
        }

        $this->actingAs($user)
            ->getJson('/api/transactions?search=kopi&per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('total', 5)
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('last_page', 3)
            ->assertJsonPath('current_page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_search_cannot_access_another_users_transactions(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');
        $ownerCategory = $this->category($owner, 'Food', 'expense');
        $otherCategory = $this->category($other, 'Food', 'expense');

        $ownerTransaction = $this->add($owner, 'expense', 20000, '2026-11-10', 'Rahasia', $ownerCategory);
        $this->add($other, 'expense', 20000, '2026-11-10', 'Rahasia', $otherCategory);

        $this->actingAs($owner)
            ->getJson('/api/transactions?search=Rahasia')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $ownerTransaction->id);
    }

    public function test_invalid_or_foreign_category_is_rejected(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');
        $otherCategory = $this->category($other, 'Food', 'expense');

        $this->actingAs($owner)
            ->getJson("/api/transactions?category_id={$otherCategory->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('category_id');

        $this->actingAs($owner)
            ->getJson('/api/transactions?category_id=999999')
            ->assertStatus(422)
            ->assertJsonValidationErrors('category_id');
    }

    public function test_invalid_date_range_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/transactions?date_from=2026-11-20&date_to=2026-11-10')
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_to');

        $this->actingAs($user)
            ->getJson('/api/transactions?date_from=20-11-2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors('date_from');
    }

    public function test_invalid_amount_range_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/transactions?amount_min=50000&amount_max=10000')
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount_max');
    }

    public function test_empty_result_returns_valid_pagination(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Food', 'expense');

        $this->add($user, 'expense', 20000, '2026-11-10', 'Makan', $category);

        $this->actingAs($user)
            ->getJson('/api/transactions?search=tidakada')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('data', []);
    }

    private function seedAllTypes(User $user): void
    {
        $incomeCategory = $this->category($user, 'Salary', 'income');
        $expenseCategory = $this->category($user, 'Food', 'expense');
        $goal = $this->goal($user);

        $this->add($user, 'income', 100000, '2026-11-10', 'Gaji', $incomeCategory);
        $this->add($user, 'expense', 30000, '2026-11-11', 'Makan', $expenseCategory);
        $this->add($user, 'saving', 50000, '2026-11-12', 'Setor', null, $goal, 'deposit');
    }

    private function add(
        User $user,
        string $type,
        int $amount,
        string $date,
        string $description,
        ?Category $category = null,
        ?SavingsGoal $goal = null,
        ?string $action = null
    ): Transaction {
        return app(TransactionService::class)->create($user, [
            'type' => $type,
            'category_id' => $category?->id,
            'savings_goal_id' => $goal?->id,
            'saving_action' => $action,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => $description,
        ]);
    }

    private function user(string $email = 'filter@example.com'): User
    {
        return User::create([
            'name' => 'Filter User',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function category(User $user, string $name, string $type): Category
    {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]);
    }

    private function goal(User $user): SavingsGoal
    {
        return $user->savingsGoals()->create([
            'name' => 'Liburan',
            'target_amount' => 1000000,
            'deadline' => '2027-01-01',
            'status' => 'active',
        ]);
    }
}
