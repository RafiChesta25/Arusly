<?php

namespace Tests\Feature\Finance;

use App\Models\Category;
use App\Models\SavingsGoal;
use App\Models\User;
use App\Notifications\AruslyNotification;
use App\Services\BudgetService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class NotificationApiTest extends TestCase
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

    private function category(User $user, string $name = 'Food'): Category
    {
        $category = $user->categories()->create([
            'name' => $name,
            'type' => 'expense',
        ]);

        $category->update(['is_active' => true]);

        return $category;
    }

    private function expense(User $user, int $amount, string $date = '2026-11-25'): void
    {
        $category = $user->categories()
            ->where('type', 'expense')
            ->where('name', 'Food')
            ->first();

        if (! $category) {
            $category = $this->category($user);
        }

        app(TransactionService::class)->create($user, [
            'type' => 'expense',
            'category_id' => $category->id,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Expense',
        ]);
    }

    private function budget(User $user, array $overrides = []): void
    {
        app(BudgetService::class)->create($user, array_merge([
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ], $overrides));
    }

    private function goal(
        User $user,
        int $target = 100000,
        ?string $deadline = null
    ): SavingsGoal {
        return $user->savingsGoals()->create([
            'name' => 'Dana Darurat',
            'target_amount' => $target,
            'deadline' => $deadline,
            'status' => 'active',
        ]);
    }

    private function income(User $user, int $amount): void
    {
        $category = $user->categories()->create([
            'name' => 'Salary',
            'type' => 'income',
        ]);
        $category->update(['is_active' => true]);

        app(TransactionService::class)->create($user, [
            'type' => 'income',
            'category_id' => $category->id,
            'amount' => $amount,
            'transaction_date' => '2026-11-25',
            'description' => 'Salary',
        ]);
    }

    private function deposit(User $user, SavingsGoal $goal, int $amount): void
    {
        app(TransactionService::class)->create($user, [
            'type' => 'saving',
            'savings_goal_id' => $goal->id,
            'saving_action' => 'deposit',
            'amount' => $amount,
            'transaction_date' => '2026-11-25',
            'description' => 'Deposit',
        ]);
    }

    public function test_guest_cannot_access_notification_endpoints(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->patchJson('/api/notifications/read-all')->assertUnauthorized();
        $this->patchJson('/api/notifications/00000000-0000-0000-0000-000000000000/read')
            ->assertUnauthorized();
    }

    public function test_index_only_returns_the_authenticated_users_notifications(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $owner->notify(new AruslyNotification([
            'title' => 'Milik owner',
            'message' => 'Pesan owner',
            'type' => 'budget_warning',
            'route' => 'budgets',
        ]));
        $other->notify(new AruslyNotification([
            'title' => 'Milik other',
            'message' => 'Pesan other',
            'type' => 'savings_deadline',
            'route' => 'savings-goals',
        ]));

        $this->actingAs($owner)
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Milik owner')
            ->assertJsonPath('data.0.message', 'Pesan owner')
            ->assertJsonPath('data.0.type', 'budget_warning')
            ->assertJsonPath('data.0.route', 'budgets')
            ->assertJsonPath('data.0.is_read', false)
            ->assertJsonPath('unread_count', 1);
    }

    public function test_index_paginates_and_returns_the_notification_shape(): void
    {
        $user = $this->user();

        foreach (range(1, 3) as $index) {
            $user->notify(new AruslyNotification([
                'title' => "Notifikasi {$index}",
                'message' => "Pesan {$index}",
                'type' => 'general',
                'route' => null,
            ]));
        }

        $response = $this->actingAs($user)
            ->getJson('/api/notifications?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('total', 3)
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('unread_count', 3);

        $item = $response->json('data.0');

        $this->assertSame(
            ['id', 'title', 'message', 'type', 'route', 'reference_type', 'reference_id', 'created_at', 'read_at', 'is_read'],
            array_keys($item)
        );
    }

    public function test_user_can_mark_one_notification_as_read(): void
    {
        $user = $this->user();
        $user->notify(new AruslyNotification([
            'title' => 'Baca saya',
            'message' => 'Pesan',
            'type' => 'general',
        ]));

        $id = $user->notifications()->firstOrFail()->id;

        $this->actingAs($user)
            ->patchJson("/api/notifications/{$id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.is_read', true)
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($user->notifications()->firstOrFail()->read_at);

        // Marking the same notification twice stays idempotent.
        $this->patchJson("/api/notifications/{$id}/read")
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $owner = $this->user('owner@example.com');
        $intruder = $this->user('intruder@example.com');

        $owner->notify(new AruslyNotification([
            'title' => 'Milik owner',
            'message' => 'Pesan',
            'type' => 'general',
        ]));

        $id = $owner->notifications()->firstOrFail()->id;

        $this->actingAs($intruder)
            ->patchJson("/api/notifications/{$id}/read")
            ->assertNotFound();

        $this->assertNull($owner->notifications()->firstOrFail()->read_at);
    }

    public function test_user_can_mark_all_notifications_as_read(): void
    {
        $user = $this->user();

        foreach (range(1, 2) as $index) {
            $user->notify(new AruslyNotification([
                'title' => "Notifikasi {$index}",
                'message' => 'Pesan',
                'type' => 'general',
            ]));
        }

        $this->actingAs($user)
            ->patchJson('/api/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('marked', 2)
            ->assertJsonPath('unread_count', 0);

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_budget_thresholds_are_notified_once_and_escalate_when_exceeded(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->budget($user);

        $this->expense($user, 85000);
        $this->expense($user, 20000);
        $this->expense($user, 5000);

        $notifications = $user->notifications()->get();

        $this->assertCount(2, $notifications);
        $this->assertEqualsCanonicalizing(
            ['budget_warning', 'budget_exceeded'],
            $notifications->pluck('data.type')->all()
        );
    }

    public function test_budget_creation_and_limit_changes_are_evaluated_against_existing_expenses(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->expense($user, 85000);
        $this->assertSame(0, $user->notifications()->count());

        $this->budget($user);
        $this->assertSame(1, $user->notifications()->count());

        app(BudgetService::class)->update(
            $user,
            $user->budgets()->firstOrFail(),
            [
                'scope' => 'overall',
                'name' => 'Monthly',
                'amount_limit' => 50000,
                'period_start' => '2026-11-01',
                'period_end' => '2026-11-30',
            ]
        );

        $this->assertCount(2, $user->notifications()->get());
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
        ]);
    }

    public function test_goal_achievement_is_notified_on_transition_and_not_repeated(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 100000);

        $this->income($user, 200000);

        $this->deposit($user, $goal, 50000);
        $this->assertSame(0, $user->notifications()->count());

        $this->deposit($user, $goal, 50000);
        $this->deposit($user, $goal, 10000);

        $notifications = $user->notifications()->get();

        $this->assertCount(1, $notifications);
        $this->assertSame('savings_achieved', $notifications->first()->data['type']);
    }

    public function test_lowering_a_goal_target_notifies_achievement(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 200000);

        $this->income($user, 200000);
        $this->deposit($user, $goal, 100000);
        $this->assertSame(0, $user->notifications()->count());

        $this->actingAs($user)
            ->putJson("/api/savings-goals/{$goal->id}", [
                'target_amount' => 100000,
            ])
            ->assertOk();

        $this->assertCount(1, $user->notifications()->get());
        $this->assertSame(
            'savings_achieved',
            $user->notifications()->firstOrFail()->data['type']
        );
    }

    public function test_scheduler_creates_deadline_and_overdue_reminders_once(): void
    {
        $this->freeze();
        $user = $this->user();

        $this->goal($user, 100000, '2026-11-30');
        $this->goal($user, 100000, '2026-11-20');
        $this->goal($user, 100000, '2026-12-30');

        Artisan::call('notifications:sync-savings');
        Artisan::call('notifications:sync-savings');

        $notifications = $user->notifications()->get();

        $this->assertCount(2, $notifications);
        $this->assertEqualsCanonicalizing(
            ['savings_deadline', 'savings_overdue'],
            $notifications->pluck('data.type')->all()
        );
    }

    public function test_scheduler_skips_completed_goals(): void
    {
        $this->freeze();
        $user = $this->user();
        $goal = $this->goal($user, 100000, '2026-11-20');

        $this->income($user, 100000);
        $this->deposit($user, $goal, 100000);

        Artisan::call('notifications:sync-savings');

        $this->assertSame(
            0,
            $user->notifications()
                ->where('data->type', 'savings_overdue')
                ->count()
        );
    }
}
