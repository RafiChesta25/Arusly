<?php

namespace Tests\Feature\Finance;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Services\BudgetService;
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

    private function category(User $user): Category
    {
        $category = $user->categories()->create([
            'name' => 'Food',
            'type' => 'expense',
        ]);

        $category->update(['is_active' => true]);

        return $category;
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
}
