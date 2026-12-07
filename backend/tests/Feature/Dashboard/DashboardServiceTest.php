<?php

namespace Tests\Feature\Dashboard;

use App\Models\SavingsGoal;
use App\Models\User;
use App\Services\DashboardService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardServiceTest extends TestCase
{
    use RefreshDatabase;

    private function freeze(): void
    {
        $this->travelTo(
            CarbonImmutable::parse('2026-11-25 10:00', 'Asia/Jakarta')
        );
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Kafka Aulia',
            'email' => 'owner@example.com',
            'password' => 'StrongPassword2026!',
        ]);
    }

    private function goal(
        User $user,
        string $name,
        int $targetAmount,
        ?string $deadline,
        string $status = 'active'
    ): SavingsGoal {
        return $user->savingsGoals()->create([
            'name' => $name,
            'target_amount' => $targetAmount,
            'deadline' => $deadline,
            'status' => $status,
        ]);
    }

    private function deposit(
        User $user,
        SavingsGoal $goal,
        int $amount,
        string $date = '2026-11-20'
    ): void {
        $user->transactions()->create([
            'category_id' => null,
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => 'deposit',
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Savings test',
            'notes' => null,
        ]);
    }

    public function test_month_end_comparison_clamps_to_last_day_of_previous_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-31 10:00', 'Asia/Jakarta'));
        $user = $this->user();

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame('2026-03-31', $payload['meta']['today']);
        $this->assertSame('2026-02-28', $payload['data']['balances']['comparison']['previous_as_of_date']);
        $this->assertSame('2026-02-28', $payload['data']['monthly_summary']['comparison_period']['end_date']);
    }

    public function test_completed_goal_is_not_selected_while_another_active_goal_is_incomplete(): void
    {
        $this->freeze();
        $user = $this->user();

        $completed = $this->goal($user, 'Target Selesai', 100000, '2026-11-01');
        $incomplete = $this->goal($user, 'Target Berjalan', 500000, '2027-01-01');

        $this->deposit($user, $completed, 100000);
        $this->deposit($user, $incomplete, 100000);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame($incomplete->id, $payload['data']['savings_goal']['id']);
    }

    public function test_dashboard_moves_to_next_incomplete_goal_after_previous_goal_reaches_target(): void
    {
        $this->freeze();
        $user = $this->user();

        $finished = $this->goal($user, 'Target Pertama', 100000, '2026-12-01');
        $next = $this->goal($user, 'Target Kedua', 200000, '2027-03-01');

        $this->deposit($user, $finished, 100000);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame($next->id, $payload['data']['savings_goal']['id']);
    }

    public function test_overdue_goal_is_prioritized_over_goals_with_future_deadline(): void
    {
        $this->freeze();
        $user = $this->user();

        $overdue = $this->goal($user, 'Target Terlewat', 100000, '2026-11-10');
        $this->goal($user, 'Target Mendatang', 100000, '2026-11-30');

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame($overdue->id, $payload['data']['savings_goal']['id']);
    }

    public function test_goal_with_nearest_deadline_is_selected_when_none_are_overdue(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->goal($user, 'Target Jauh', 100000, '2027-06-01');
        $nearest = $this->goal($user, 'Target Dekat', 100000, '2027-01-15');

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame($nearest->id, $payload['data']['savings_goal']['id']);
    }

    public function test_archived_goal_is_not_shown(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->goal($user, 'Target Arsip', 100000, '2026-11-01', 'archived');

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertNull($payload['data']['savings_goal']);
    }

    public function test_goal_without_deadline_is_shown_when_no_other_goal_is_more_prioritized(): void
    {
        $this->freeze();
        $user = $this->user();

        $completed = $this->goal($user, 'Target Selesai', 100000, '2026-11-30');
        $withoutDeadline = $this->goal($user, 'Tanpa Tenggat', 100000, null);

        $this->deposit($user, $completed, 100000);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame($withoutDeadline->id, $payload['data']['savings_goal']['id']);
        $this->assertNull($payload['data']['savings_goal']['deadline']);
    }

    public function test_completed_goals_stay_active_and_dashboard_returns_one_when_all_are_complete(): void
    {
        $this->freeze();
        $user = $this->user();

        $first = $this->goal($user, 'Target Pertama', 100000, '2026-11-01');
        $second = $this->goal($user, 'Target Kedua', 200000, '2026-12-01');

        $this->deposit($user, $first, 100000);
        $this->deposit($user, $second, 200000);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertNotNull($payload['data']['savings_goal']);
        $this->assertEquals(100, $payload['data']['savings_goal']['progress_percentage']);
        $this->assertSame('active', $first->fresh()->status);
        $this->assertSame('active', $second->fresh()->status);
    }

    public function test_same_day_saving_is_included_in_dashboard_progress(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 'Target Hari Ini', 100000, '2026-12-01');

        $this->deposit($user, $goal, 50000, '2026-11-25');

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame('50000', $payload['data']['savings_goal']['accumulated_amount']);
        $this->assertEquals(50, $payload['data']['savings_goal']['progress_percentage']);
    }

    public function test_overfunded_goal_keeps_actual_balance_and_caps_progress(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 'Target Terlampaui', 100000, '2026-12-01');

        $this->deposit($user, $goal, 150000);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame('150000', $payload['data']['savings_goal']['accumulated_amount']);
        $this->assertEquals(100, $payload['data']['savings_goal']['progress_percentage']);
        $this->assertSame('0', $payload['data']['savings_goal']['remaining_amount']);
    }

    public function test_withdrawal_lowers_dashboard_progress(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 'Target Penarikan', 100000, '2026-12-01');

        $this->deposit($user, $goal, 100000);

        $user->transactions()->create([
            'category_id' => null,
            'savings_goal_id' => $goal->id,
            'type' => 'saving',
            'saving_action' => 'withdrawal',
            'amount' => 40000,
            'transaction_date' => '2026-11-24',
            'description' => 'Withdrawal test',
            'notes' => null,
        ]);

        $payload = app(DashboardService::class)->build($user, '7d');

        $this->assertSame('60000', $payload['data']['savings_goal']['accumulated_amount']);
        $this->assertEquals(60, $payload['data']['savings_goal']['progress_percentage']);
    }
}
