<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransactionReferenceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_reference_endpoints(): void
    {
        $this->getJson('/api/categories')
            ->assertUnauthorized();

        $this->getJson('/api/savings-goals?for_action=deposit')
            ->assertUnauthorized();
    }

    public function test_categories_only_return_active_categories_owned_by_user(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $expense = $this->category($owner, 'Makan', 'expense');
        $this->category($owner, 'Gaji', 'income');
        $this->category($owner, 'Tidak Aktif', 'expense', false);
        $this->category($other, 'Kategori Orang Lain', 'expense');

        $this->actingAs($owner)
            ->getJson('/api/categories?type=expense&user_id='.$other->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $expense->id)
            ->assertJsonPath('data.0.name', 'Makan')
            ->assertJsonPath('data.0.type', 'expense')
            ->assertJsonPath('data.0.icon', 'utensils');
    }

    public function test_invalid_category_type_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/categories?type=saving')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_deposit_options_only_return_active_goals_owned_by_user(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $active = $this->goal($owner, 'Liburan', 'active');
        $this->goal($owner, 'Rumah', 'paused');
        $this->goal($owner, 'Laptop', 'archived');
        $this->goal($other, 'Goal Orang Lain', 'active');

        $this->actingAs($owner)
            ->getJson('/api/savings-goals?for_action=deposit&user_id='.$other->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.name', 'Liburan')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.target_amount', '1000000');
    }

    public function test_withdrawal_options_return_active_and_paused_goals(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $active = $this->goal($owner, 'Liburan', 'active');
        $paused = $this->goal($owner, 'Rumah', 'paused');
        $this->goal($owner, 'Laptop', 'archived');
        $this->goal($other, 'Goal Orang Lain', 'active');

        $this->actingAs($owner)
            ->getJson('/api/savings-goals?for_action=withdrawal')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.1.id', $paused->id)
            ->assertJsonMissing([
                'name' => 'Laptop',
            ]);
    }

    public function test_invalid_or_missing_savings_action_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->getJson('/api/savings-goals')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('for_action');

        $this->actingAs($user)
            ->getJson('/api/savings-goals?for_action=transfer')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('for_action');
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
        string $type,
        bool $isActive = true
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'icon' => 'utensils',
            'is_active' => $isActive,
        ]);
    }

    private function goal(
        User $user,
        string $name,
        string $status
    ): SavingsGoal {
        return $user->savingsGoals()->create([
            'name' => $name,
            'target_amount' => 1000000,
            'deadline' => '2027-12-31',
            'status' => $status,
        ]);
    }

    public function test_user_can_create_own_category(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $this->actingAs($owner)
            ->postJson('/api/categories', [
                'name' => '  Belanja Harian  ',
                'type' => 'expense',
                'icon' => 'utensils',
                'user_id' => $other->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Belanja Harian')
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.icon', 'utensils');

        $this->assertDatabaseHas('categories', [
            'user_id' => $owner->id,
            'name' => 'Belanja Harian',
            'type' => 'expense',
            'icon' => 'utensils',
            'is_active' => true,
        ]);

        $this->assertDatabaseMissing('categories', [
            'user_id' => $other->id,
            'name' => 'Belanja Harian',
        ]);
    }

    public function test_duplicate_category_name_for_same_type_is_rejected(): void
    {
        $user = $this->user();

        $this->category($user, 'Makan', 'expense');

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Makan',
                'type' => 'expense',
                'icon' => 'utensils',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_same_category_name_can_exist_for_different_types(): void
    {
        $user = $this->user();

        $this->category($user, 'Bonus', 'income');

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Bonus',
                'type' => 'expense',
                'icon' => 'wallet',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Bonus')
            ->assertJsonPath('data.type', 'expense')
            ->assertJsonPath('data.icon', 'wallet');
    }

    public function test_invalid_category_creation_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Kategori Tes',
                'type' => 'saving',
                'icon' => 'utensils',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => '   ',
                'type' => 'expense',
                'icon' => 'utensils',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

    public function test_user_can_create_category_with_icon(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Makan dan Minum',
                'type' => 'expense',
                'icon' => 'utensils',
            ])
            ->assertCreated()
            ->assertJsonPath('data.icon', 'utensils');
    }

    public function test_invalid_category_icon_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Kategori Baru',
                'type' => 'expense',
                'icon' => 'random-icon',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('icon');
    }

    public function test_missing_category_icon_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => 'Kategori Tanpa Ikon',
                'type' => 'expense',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('icon');
    }

    public function test_guest_cannot_create_category(): void
    {
        $this->postJson('/api/categories', [
            'name' => 'Makan',
            'type' => 'expense',
            'icon' => 'utensils',
        ])->assertUnauthorized();
    }

    public function test_different_users_can_create_same_category_name(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $this->category($owner, 'Makan', 'expense');

        $this->actingAs($other)
            ->postJson('/api/categories', [
                'name' => 'Makan',
                'type' => 'expense',
                'icon' => 'utensils',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('categories', [
            'user_id' => $owner->id,
            'name' => 'Makan',
            'type' => 'expense',
        ]);

        $this->assertDatabaseHas('categories', [
            'user_id' => $other->id,
            'name' => 'Makan',
            'type' => 'expense',
        ]);
    }

    public function test_category_name_maximum_length_is_100_characters(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/categories', [
                'name' => str_repeat('A', 100),
                'type' => 'expense',
                'icon' => 'utensils',
            ])
            ->assertCreated();

        $this->postJson('/api/categories', [
            'name' => str_repeat('B', 101),
            'type' => 'expense',
            'icon' => 'utensils',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
    }

}
