<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\User;
use App\Services\BudgetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BudgetServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_overall_budget_is_created(): void
    {
        $user = $this->user('owner@example.com');

        $budget = $this->service()->create($user, $this->payload());

        $this->assertSame($user->id, $budget->user_id);
        $this->assertSame('overall', $budget->scope);
        $this->assertNull($budget->category_id);
        $this->assertSame(100000, $budget->amount_limit);
    }

    public function test_category_budget_with_own_expense_category_is_created(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');

        $budget = $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ]));

        $this->assertSame($category->id, $budget->category_id);
    }

    public function test_income_category_is_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Salary', 'income');

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ])));
    }

    public function test_another_users_category_is_rejected(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $category = $this->category($owner, 'Food', 'expense');

        $this->assertRejected(fn () => $this->service()->create($intruder, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ])));
    }

    public function test_inactive_category_is_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense', false);

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ])));
    }

    public function test_overlapping_overall_budgets_are_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $this->service()->create($user, $this->payload());

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'period_start' => '2026-11-15',
            'period_end' => '2026-12-15',
        ])));
    }

    public function test_overlapping_budgets_for_the_same_category_are_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');

        $this->service()->create($user, $this->payload(['scope' => 'category', 'category_id' => $category->id]));

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
            'period_start' => '2026-11-20',
            'period_end' => '2026-12-20',
        ])));
    }

    public function test_budgets_for_different_categories_may_overlap(): void
    {
        $user = $this->user('owner@example.com');
        $food = $this->category($user, 'Food', 'expense');
        $transport = $this->category($user, 'Transport', 'expense');

        $this->service()->create($user, $this->payload(['scope' => 'category', 'category_id' => $food->id]));
        $second = $this->service()->create($user, $this->payload(['scope' => 'category', 'category_id' => $transport->id]));

        $this->assertSame($transport->id, $second->category_id);
    }

    public function test_overall_and_category_budgets_may_overlap(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');

        $this->service()->create($user, $this->payload());
        $categoryBudget = $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ]));

        $this->assertSame('category', $categoryBudget->scope);
    }

    public function test_adjacent_periods_do_not_overlap(): void
    {
        $user = $this->user('owner@example.com');

        $this->service()->create($user, $this->payload());
        $december = $this->service()->create($user, $this->payload([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ]));

        $this->assertSame('2026-12-01', $december->period_start->toDateString());
    }

    public function test_periods_sharing_one_boundary_date_overlap(): void
    {
        $user = $this->user('owner@example.com');

        $this->service()->create($user, $this->payload(['period_end' => '2026-11-30']));

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'period_start' => '2026-11-30',
            'period_end' => '2026-12-31',
        ])));
    }

    public function test_period_ending_on_existing_start_date_overlaps(): void
    {
        $user = $this->user('owner@example.com');

        $this->service()->create($user, $this->payload([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ]));

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'period_start' => '2026-11-01',
            'period_end' => '2026-12-01',
        ])));
    }

    public function test_reversed_period_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'period_start' => '2026-12-01',
            'period_end' => '2026-11-01',
        ])));
    }

    public function test_update_excludes_itself_from_the_overlap_check(): void
    {
        $user = $this->user('owner@example.com');
        $budget = $this->service()->create($user, $this->payload());
        $other = $this->service()->create($user, $this->payload([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ]));

        $updated = $this->service()->update($user, $budget, $this->payload(['name' => 'November revised']));
        $this->assertSame('November revised', $updated->name);

        $this->assertRejected(fn () => $this->service()->update($user, $other, $this->payload([
            'period_start' => '2026-11-10',
            'period_end' => '2026-12-10',
        ])));
    }

    public function test_user_cannot_update_another_users_budget(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $budget = $this->service()->create($owner, $this->payload());

        $this->assertRejected(
            fn () => $this->service()->update($intruder, $budget, $this->payload(['name' => 'Hijacked'])),
            'Budget not found.',
        );
        $this->assertSame('Monthly', $budget->fresh()->name);
    }

    public function test_update_rejects_a_stale_budget_model_with_a_tampered_owner(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $budget = $this->service()->create($owner, $this->payload());

        $budget->user_id = $intruder->id;

        $this->assertRejected(
            fn () => $this->service()->update($intruder, $budget, $this->payload(['name' => 'Hijacked'])),
            'Budget not found.',
        );
        $this->assertSame('Monthly', $budget->fresh()->name);
    }

    public function test_update_of_own_category_budget_succeeds(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');
        $budget = $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ]));

        $updated = $this->service()->update($user, $budget, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
            'name' => 'Food revised',
        ]));

        $this->assertSame('Food revised', $updated->name);
        $this->assertSame($category->id, $updated->category_id);
    }

    public function test_update_with_a_deactivated_category_is_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');
        $budget = $this->service()->create($user, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
        ]));

        $category->update(['is_active' => false]);

        $this->assertRejected(fn () => $this->service()->update($user, $budget, $this->payload([
            'scope' => 'category',
            'category_id' => $category->id,
            'name' => 'Food revised',
        ])));
        $this->assertSame('Monthly', $budget->fresh()->name);
    }

    public function test_overall_budget_with_a_category_is_rejected(): void
    {
        $user = $this->user('owner@example.com');
        $category = $this->category($user, 'Food', 'expense');

        $this->assertRejected(fn () => $this->service()->create($user, $this->payload([
            'category_id' => $category->id,
        ])));
    }

    public function test_user_id_from_input_cannot_change_ownership(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');

        $budget = $this->service()->create($intruder, $this->payload(['user_id' => $owner->id]));

        $this->assertSame($intruder->id, $budget->user_id);
    }

    public function test_category_budget_requires_category_id(): void
    {
        $user = $this->user('owner@example.com');

        $this->assertRejected(fn () => $this->service()->create(
            $user,
            $this->payload([
                'scope' => 'category',
            ])
        ));
    }

    public function test_invalid_budget_scope_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->assertRejected(fn () => $this->service()->create(
            $user,
            $this->payload([
                'scope' => 'invalid',
            ])
        ));
    }

    public function test_amount_limit_above_maximum_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->assertRejected(fn () => $this->service()->create(
            $user,
            $this->payload([
                'amount_limit' => 1000000000001,
            ])
        ));
    }

    public function test_zero_amount_limit_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->assertRejected(fn () => $this->service()->create(
            $user,
            $this->payload([
                'amount_limit' => 0,
            ])
        ));
    }

    private function service(): BudgetService
    {
        return app(BudgetService::class);
    }

    private function user(string $email): User
    {
        return User::create(['name' => 'User', 'email' => $email, 'password' => 'x']);
    }

    private function category(User $user, string $name, string $type, bool $active = true): Category
    {
        $category = $user->categories()->create(['name' => $name, 'type' => $type]);
        $category->update(['is_active' => $active]);

        return $category;
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ];
    }

    private function assertRejected(callable $callback, ?string $message = null): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            if ($message !== null) {
                $this->assertContains($message, $exception->errors()['budget'] ?? []);
            }

            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected a validation error.');
    }

    public function test_update_rejects_another_users_category(): void
    {
        $owner = $this->user('owner@example.com');
        $otherUser = $this->user('other@example.com');

        $ownCategory = $this->category($owner, 'Food', 'expense');
        $foreignCategory = $this->category($otherUser, 'Transport', 'expense');

        $budget = $this->service()->create($owner, $this->payload([
            'scope' => 'category',
            'category_id' => $ownCategory->id,
        ]));

        $this->assertRejected(fn () => $this->service()->update(
            $owner,
            $budget,
            $this->payload([
                'scope' => 'category',
                'category_id' => $foreignCategory->id,
            ])
        ));

        $this->assertSame(
            $ownCategory->id,
            $budget->fresh()->category_id
        );
    }
}
