<?php

namespace Tests\Feature\Finance;

use App\Models\SavingsGoal;
use App\Models\Transaction;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsGoalApiTest extends TestCase
{
    use RefreshDatabase;

    private function freeze(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-11-25 10:00', 'Asia/Jakarta')
        );
    }

    private function user(string $email = 'owner@example.com'): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function goal(
        User $user,
        string $name = 'Dana Darurat',
        int $targetAmount = 1000000,
        string $status = 'active'
    ): SavingsGoal {
        return $user->savingsGoals()->create([
            'name' => $name,
            'target_amount' => $targetAmount,
            'deadline' => '2027-12-31',
            'status' => $status,
        ]);
    }

    private function savingTransaction(
        User $user,
        SavingsGoal $goal,
        string $action,
        int $amount,
        string $date = '2026-11-20'
    ): Transaction {
        return $user->transactions()->create([
            'category_id' => null,
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => $action,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Savings test',
            'notes' => null,
        ]);
    }

    public function test_guest_cannot_access_savings_goal_management_endpoints(): void
    {
        $this->getJson('/api/savings-goals/manage')->assertUnauthorized();

        $this->postJson('/api/savings-goals', [
            'name' => 'Dana Darurat',
            'target_amount' => 1000000,
        ])->assertUnauthorized();

        $this->putJson('/api/savings-goals/1', [
            'name' => 'Target Baru',
        ])->assertUnauthorized();

        $this->deleteJson('/api/savings-goals/1')->assertUnauthorized();
    }

    public function test_user_can_create_an_active_goal_and_cannot_spoof_owner_or_status(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $response = $this->actingAs($owner)->postJson('/api/savings-goals', [
            'name' => '  Dana Darurat  ',
            'target_amount' => 5000000,
            'deadline' => '2027-12-31',
            'status' => 'archived',
            'user_id' => $other->id,
        ]);

        $response->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.name', 'Dana Darurat')
            ->assertJsonPath('data.target_amount', '5000000')
            ->assertJsonPath('data.accumulated_amount', '0')
            ->assertJsonPath('data.remaining_amount', '5000000')
            ->assertJsonPath('data.progress_percentage', 0)
            ->assertJsonPath('data.transaction_count', 0)
            ->assertJsonPath('data.deadline', '2027-12-31')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('savings_goals', [
            'user_id' => $owner->id,
            'name' => 'Dana Darurat',
            'status' => 'active',
        ]);

        $this->assertDatabaseMissing('savings_goals', [
            'user_id' => $other->id,
            'name' => 'Dana Darurat',
        ]);
    }

    public function test_goal_icon_is_persisted_on_create_and_updated_on_edit(): void
    {
        $user = $this->user();

        $response = $this->actingAs($user)->postJson('/api/savings-goals', [
            'name' => 'Liburan ke Bali',
            'icon' => 'plane',
            'target_amount' => 5000000,
        ]);

        $response->assertCreated()->assertJsonPath('data.icon', 'plane');

        $goalId = $response->json('data.id');

        $this->putJson('/api/savings-goals/'.$goalId, ['icon' => 'home'])
            ->assertOk()
            ->assertJsonPath('data.icon', 'home');

        $this->assertDatabaseHas('savings_goals', ['id' => $goalId, 'icon' => 'home']);
    }

    public function test_goal_icon_is_optional_and_invalid_icon_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)->postJson('/api/savings-goals', [
            'name' => 'Target Lama',
            'target_amount' => 1000000,
        ])->assertCreated()->assertJsonPath('data.icon', null);

        $this->postJson('/api/savings-goals', [
            'name' => 'Ikon Tidak Valid',
            'icon' => 'rocket',
            'target_amount' => 1000000,
        ])->assertUnprocessable()->assertJsonValidationErrors('icon');
    }

    public function test_goal_creation_accepts_a_null_deadline(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/savings-goals', [
                'name' => 'Dana Pendidikan',
                'target_amount' => 25000000,
                'deadline' => null,
            ])
            ->assertCreated()
            ->assertJsonPath('data.deadline', null)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_invalid_goal_creation_is_rejected(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->postJson('/api/savings-goals', [
                'name' => '   ',
                'target_amount' => 1000000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $this->postJson('/api/savings-goals', [
            'name' => 'Target Tidak Valid',
            'target_amount' => 0,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_amount');

        $this->postJson('/api/savings-goals', [
            'name' => 'Tanggal Tidak Valid',
            'target_amount' => 1000000,
            'deadline' => '31-12-2027',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('deadline');

        $this->assertDatabaseCount('savings_goals', 0);
    }

    public function test_management_list_returns_only_owned_goals_and_current_progress(): void
    {
        $this->freeze();

        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $active = $this->goal($owner, 'Dana Darurat', 100000);
        $paused = $this->goal($owner, 'Dana Rumah', 500000, 'paused');
        $this->goal($owner, 'Target Arsip', 1000000, 'archived');
        $this->goal($other, 'Milik Pengguna Lain', 900000);

        $this->savingTransaction($owner, $active, 'deposit', 300000);
        $this->savingTransaction($owner, $active, 'withdrawal', 100000);
        $this->savingTransaction($owner, $paused, 'deposit', 200000);

        $response = $this->actingAs($owner)
            ->getJson('/api/savings-goals/manage?user_id='.$other->id);

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.accumulated_amount', '200000')
            ->assertJsonPath('data.0.remaining_amount', '0')
            ->assertJsonPath('data.0.progress_percentage', 100)
            ->assertJsonPath('data.0.transaction_count', 2)
            ->assertJsonPath('data.1.id', $paused->id)
            ->assertJsonPath('data.1.status', 'paused')
            ->assertJsonPath('data.1.accumulated_amount', '200000');

        $this->assertStringNotContainsString(
            'Milik Pengguna Lain',
            $response->getContent()
        );
    }

    public function test_user_can_update_goal_details_and_status(): void
    {
        $user = $this->user();
        $goal = $this->goal($user);

        $this->actingAs($user)
            ->putJson('/api/savings-goals/'.$goal->id, [
                'name' => '  Dana Rumah  ',
                'target_amount' => 25000000,
                'deadline' => '2028-06-30',
                'status' => 'paused',
                'user_id' => 999999,
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $goal->id)
            ->assertJsonPath('data.name', 'Dana Rumah')
            ->assertJsonPath('data.target_amount', '25000000')
            ->assertJsonPath('data.deadline', '2028-06-30')
            ->assertJsonPath('data.status', 'paused');

        $this->assertDatabaseHas('savings_goals', [
            'id' => $goal->id,
            'user_id' => $user->id,
            'name' => 'Dana Rumah',
            'target_amount' => 25000000,
            'status' => 'paused',
        ]);
    }

    public function test_paused_goal_can_be_reactivated_and_active_goal_can_be_archived(): void
    {
        $user = $this->user();
        $goal = $this->goal($user, status: 'paused');

        $this->actingAs($user)
            ->putJson('/api/savings-goals/'.$goal->id, ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->putJson('/api/savings-goals/'.$goal->id, ['status' => 'archived'])
            ->assertOk()
            ->assertJsonPath('data.status', 'archived');
    }

    public function test_archived_goal_cannot_be_reactivated(): void
    {
        $user = $this->user();
        $goal = $this->goal($user, status: 'archived');

        $this->actingAs($user)
            ->putJson('/api/savings-goals/'.$goal->id, ['status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->assertSame('archived', $goal->fresh()->status);
    }

    public function test_update_rejects_empty_or_invalid_payload(): void
    {
        $user = $this->user();
        $goal = $this->goal($user);

        $this->actingAs($user)
            ->putJson('/api/savings-goals/'.$goal->id, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('savings_goal');

        $this->putJson('/api/savings-goals/'.$goal->id, [
            'status' => 'deleted',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->putJson('/api/savings-goals/'.$goal->id, [
            'target_amount' => -1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('target_amount');
    }

    public function test_user_cannot_update_another_users_goal(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $goal = $this->goal($owner);

        $this->actingAs($intruder)
            ->putJson('/api/savings-goals/'.$goal->id, [
                'name' => 'Diambil Alih',
            ])
            ->assertNotFound();

        $this->assertSame('Dana Darurat', $goal->fresh()->name);
    }

    public function test_user_can_delete_goal_without_transactions(): void
    {
        $user = $this->user();
        $goal = $this->goal($user);

        $this->actingAs($user)
            ->deleteJson('/api/savings-goals/'.$goal->id)
            ->assertNoContent()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertDatabaseMissing('savings_goals', [
            'id' => $goal->id,
        ]);
    }

    public function test_goal_with_transactions_cannot_be_deleted(): void
    {
        $user = $this->user();
        $goal = $this->goal($user);
        $this->savingTransaction($user, $goal, 'deposit', 100000);

        $this->actingAs($user)
            ->deleteJson('/api/savings-goals/'.$goal->id)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('savings_goal');

        $this->assertDatabaseHas('savings_goals', [
            'id' => $goal->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_user_cannot_delete_another_users_goal(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');
        $goal = $this->goal($owner);

        $this->actingAs($intruder)
            ->deleteJson('/api/savings-goals/'.$goal->id)
            ->assertNotFound();

        $this->assertDatabaseHas('savings_goals', [
            'id' => $goal->id,
            'user_id' => $owner->id,
        ]);
    }
}
