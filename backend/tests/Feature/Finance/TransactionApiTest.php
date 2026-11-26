<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_transaction_endpoints(): void
    {
        $this->getJson('/api/transactions')->assertUnauthorized();
        $this->getJson('/api/transactions/1')->assertUnauthorized();
        $this->putJson('/api/transactions/1', [])->assertUnauthorized();
        $this->deleteJson('/api/transactions/1')->assertUnauthorized();
    }

    public function test_index_only_returns_authenticated_users_transactions(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $incomeCategory = $this->category($owner, 'Salary', 'income');
        $expenseCategory = $this->category($owner, 'Food', 'expense');
        $otherCategory = $this->category($other, 'Salary', 'income');

        $income = $this->createTransaction(
            $owner,
            $this->incomePayload($incomeCategory)
        );

        $this->createTransaction(
            $owner,
            $this->expensePayload($expenseCategory)
        );

        $this->createTransaction(
            $other,
            $this->incomePayload($otherCategory)
        );

        $response = $this->actingAs($owner)
            ->getJson('/api/transactions?type=income&per_page=1');

        $response->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('data.0.id', $income->id)
            ->assertJsonPath('data.0.type', 'income');

        $this->assertStringNotContainsString(
            'other@example.com',
            $response->getContent()
        );
    }

    public function test_user_can_view_their_own_transaction(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $user,
            $this->incomePayload($category)
        );

        $this->actingAs($user)
            ->getJson("/api/transactions/{$transaction->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $transaction->id)
            ->assertJsonPath('data.type', 'income')
            ->assertJsonPath('data.amount', '100000');
    }

    public function test_user_cannot_view_another_users_transaction(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $category = $this->category($owner, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $owner,
            $this->incomePayload($category)
        );

        $this->actingAs($other)
            ->getJson("/api/transactions/{$transaction->id}")
            ->assertNotFound();
    }

    public function test_user_can_update_their_own_transaction(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $user,
            $this->incomePayload($category)
        );

        $payload = $this->incomePayload($category, [
            'amount' => 150000,
            'description' => 'Updated salary',
        ]);

        $this->actingAs($user)
            ->putJson("/api/transactions/{$transaction->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.id', $transaction->id)
            ->assertJsonPath('data.amount', '150000')
            ->assertJsonPath('data.description', 'Updated salary');

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'user_id' => $user->id,
            'amount' => 150000,
        ]);
    }

    public function test_user_cannot_update_another_users_transaction(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $category = $this->category($owner, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $owner,
            $this->incomePayload($category)
        );

        $otherCategory = $this->category($other, 'Salary', 'income');

        $this->actingAs($other)
            ->putJson(
                "/api/transactions/{$transaction->id}",
                $this->incomePayload($otherCategory, ['amount' => 200000])
            )
            ->assertNotFound();

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'user_id' => $owner->id,
            'amount' => 100000,
        ]);
    }

    public function test_user_can_delete_their_own_transaction(): void
    {
        $user = $this->user();
        $category = $this->category($user, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $user,
            $this->incomePayload($category)
        );

        $this->actingAs($user)
            ->deleteJson("/api/transactions/{$transaction->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('transactions', [
            'id' => $transaction->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_transaction(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $category = $this->category($owner, 'Salary', 'income');

        $transaction = $this->createTransaction(
            $owner,
            $this->incomePayload($category)
        );

        $this->actingAs($other)
            ->deleteJson("/api/transactions/{$transaction->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'user_id' => $owner->id,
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
        string $name,
        string $type
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]);
    }

    private function createTransaction(User $user, array $payload): Transaction
    {
        return app(TransactionService::class)->create($user, $payload);
    }

    private function incomePayload(
        Category $category,
        array $overrides = []
    ): array {
        return array_merge([
            'type' => 'income',
            'category_id' => $category->id,
            'amount' => 100000,
            'transaction_date' => '2026-11-24',
            'description' => 'Salary',
        ], $overrides);
    }

    private function expensePayload(
        Category $category,
        array $overrides = []
    ): array {
        return array_merge([
            'type' => 'expense',
            'category_id' => $category->id,
            'amount' => 30000,
            'transaction_date' => '2026-11-24',
            'description' => 'Food',
        ], $overrides);
    }
}
