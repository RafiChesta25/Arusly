<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\IdempotencyKey;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_a_transaction(): void
    {
        $response = $this->withHeader('Idempotency-Key', 'guest-key-001')
            ->postJson('/api/transactions', $this->incomePayload(1));

        $response->assertUnauthorized();
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_idempotency_key_header_is_required(): void
    {
        $user = $this->user();
        $category = $this->category($user);

        $this->actingAs($user)
            ->postJson('/api/transactions', $this->incomePayload($category->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_first_request_creates_transaction_and_replay_returns_same_snapshot(): void
    {
        $user = $this->user();
        $category = $this->category($user);
        $payload = $this->incomePayload($category->id);
        $key = '2bb08e56-a6bd-4b34-8f7d-99a6b2b2e734';

        $first = $this->actingAs($user)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $payload);

        $first->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'false')
            ->assertJsonPath('data.type', 'income')
            ->assertJsonPath('data.amount', '100000');

        $transactionId = $first->json('data.id');

        $second = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $payload);

        $second->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true')
            ->assertJsonPath('data.id', $transactionId)
            ->assertExactJson($first->json());

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);

        $record = IdempotencyKey::query()->firstOrFail();
        $this->assertSame(hash('sha256', $key), $record->idempotency_key_hash);
        $this->assertNotSame($key, $record->idempotency_key_hash);
        $this->assertSame(201, $record->response_status);
        $this->assertEquals($first->json(), $record->response_body);
    }

    public function test_numeric_string_and_integer_amounts_are_the_same_payload(): void
    {
        $user = $this->user();
        $category = $this->category($user);
        $key = 'normalized-number-key';

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $this->incomePayload($category->id, ['amount' => 100000]))
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'false');

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $this->incomePayload($category->id, ['amount' => '100000']))
            ->assertCreated()
            ->assertHeader('Idempotency-Replayed', 'true');

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    public function test_same_key_with_different_payload_returns_conflict(): void
    {
        $user = $this->user();
        $category = $this->category($user);
        $key = 'same-key-different-payload';

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $this->incomePayload($category->id))
            ->assertCreated();

        $changedPayload = $this->incomePayload($category->id, [
            'amount' => 200000,
        ]);

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $changedPayload)
            ->assertStatus(409)
            ->assertJsonPath('message', 'This Idempotency-Key has already been used with a different request payload.');

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    public function test_same_key_is_scoped_per_user(): void
    {
        $firstUser = $this->user('first@example.com');
        $secondUser = $this->user('second@example.com');
        $firstCategory = $this->category($firstUser);
        $secondCategory = $this->category($secondUser);
        $key = 'same-key-two-users';

        $this->actingAs($firstUser)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $this->incomePayload($firstCategory->id))
            ->assertCreated();

        $this->actingAs($secondUser)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/transactions', $this->incomePayload($secondCategory->id))
            ->assertCreated();

        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('idempotency_keys', 2);
        $this->assertSame(1, Transaction::query()->where('user_id', $firstUser->id)->count());
        $this->assertSame(1, Transaction::query()->where('user_id', $secondUser->id)->count());
    }

    public function test_different_keys_can_create_identical_transactions(): void
    {
        $user = $this->user();
        $category = $this->category($user);
        $payload = $this->incomePayload($category->id);

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'different-key-one')
            ->postJson('/api/transactions', $payload)
            ->assertCreated();

        $this->withHeader('Idempotency-Key', 'different-key-two')
            ->postJson('/api/transactions', $payload)
            ->assertCreated();

        $this->assertDatabaseCount('transactions', 2);
        $this->assertDatabaseCount('idempotency_keys', 2);
    }

    public function test_invalid_transaction_does_not_persist_idempotency_record(): void
    {
        $user = $this->user();
        $inactiveCategory = $this->category($user, false);

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'invalid-transaction-key')
            ->postJson('/api/transactions', $this->incomePayload($inactiveCategory->id))
            ->assertUnprocessable();

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    public function test_idempotency_key_with_spaces_is_rejected(): void
    {
        $user = $this->user();
        $category = $this->category($user);

        $this->actingAs($user)
            ->withHeader('Idempotency-Key', 'invalid key with spaces')
            ->postJson('/api/transactions', $this->incomePayload($category->id))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('idempotency_keys', 0);
    }

    private function user(string $email = 'owner@example.com'): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function category(User $user, bool $active = true): Category
    {
        return $user->categories()->create([
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => $active,
        ]);
    }

    private function incomePayload(int $categoryId, array $overrides = []): array
    {
        return array_merge([
            'type' => 'income',
            'category_id' => $categoryId,
            'amount' => 100000,
            'transaction_date' => '2026-11-24',
            'description' => 'Salary',
        ], $overrides);
    }
}
