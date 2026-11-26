<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavingsGoalTargetAmountTest extends TestCase
{
    use RefreshDatabase;

    public function test_target_amount_of_one_rupiah_is_accepted(): void
    {
        $goal = $this->user('owner@example.com')->savingsGoals()->create([
            'name' => 'Emergency',
            'target_amount' => 1,
        ]);

        $this->assertSame(1, $goal->target_amount);
    }

    public function test_target_amount_of_zero_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->expectException(QueryException::class);

        $user->savingsGoals()->create(['name' => 'Emergency', 'target_amount' => 0]);
    }

    public function test_negative_target_amount_is_rejected(): void
    {
        $user = $this->user('owner@example.com');

        $this->expectException(QueryException::class);

        $user->savingsGoals()->create(['name' => 'Emergency', 'target_amount' => -5]);
    }

    public function test_updating_target_amount_to_zero_is_rejected(): void
    {
        $goal = $this->user('owner@example.com')->savingsGoals()->create([
            'name' => 'Emergency',
            'target_amount' => 100000,
        ]);

        $this->expectException(QueryException::class);

        $goal->update(['target_amount' => 0]);
    }

    public function test_updating_target_amount_to_a_positive_value_is_accepted(): void
    {
        $goal = $this->user('owner@example.com')->savingsGoals()->create([
            'name' => 'Emergency',
            'target_amount' => 100000,
        ]);

        $goal->update(['target_amount' => 250000]);

        $this->assertSame(250000, $goal->fresh()->target_amount);
    }

    public function test_ownership_is_still_enforced(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');

        $goal = $intruder->savingsGoals()->create([
            'user_id' => $owner->id,
            'name' => 'Emergency',
            'target_amount' => 100000,
        ]);

        $this->assertSame($intruder->id, $goal->user_id);
        $this->assertFalse($goal->isFillable('user_id'));
        $this->assertSame(0, $owner->savingsGoals()->whereKey($goal->id)->count());
    }

    private function user(string $email): User
    {
        return User::create(['name' => 'User', 'email' => $email, 'password' => 'x']);
    }
}
