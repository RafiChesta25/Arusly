<?php

namespace Tests\Feature\Finance;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BudgetOverviewApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 11, 21, 10, 0, 0, 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_cannot_access_overview(): void
    {
        $this->getJson('/api/budgets/overview')->assertUnauthorized();
    }

    public function test_overview_response_is_private_and_not_cached(): void
    {
        $response = $this->actingAs($this->user())
            ->getJson('/api/budgets/overview')
            ->assertOk();

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
        $this->assertStringContainsString(
            'private',
            $response->headers->get('Cache-Control')
        );
    }

    public function test_overall_and_category_with_identical_dates_share_one_group(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');
        $transport = $this->category($user, 'Transport');

        $this->budget($user, ['amount_limit' => 1000000]);
        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_limit' => 300000,
            'name' => 'Food',
        ]);
        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $transport->id,
            'amount_limit' => 200000,
            'name' => 'Transport',
        ]);

        $data = $this->overview($user);

        $this->assertCount(1, $data['period_groups']);

        $group = $data['period_groups'][0];

        $this->assertSame('2026-11-01_2026-11-30', $group['period_key']);
        $this->assertSame('overall', $group['scope']['used']);
        $this->assertSame('1000000', $group['summary']['total_budget']);
        $this->assertSame(2, $group['scope']['category_budget_count']);
        $this->assertSame('available', $group['summary']['reserve']['status']);
        $this->assertSame('500000', $group['summary']['reserve']['amount']);
    }

    public function test_different_periods_are_separate_and_category_only_has_no_reserve(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->budget($user, ['amount_limit' => 1000000]);
        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_limit' => 200000,
            'name' => 'Food October',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
        ]);

        $data = $this->overview($user);

        $this->assertCount(2, $data['period_groups']);

        $october = $this->group($data, '2026-10-01_2026-10-31');

        $this->assertSame('category', $october['scope']['used']);
        $this->assertSame('200000', $october['summary']['total_budget']);
        $this->assertSame('unavailable', $october['summary']['reserve']['status']);
        $this->assertNull($october['summary']['reserve']['amount']);
    }

    public function test_overall_counts_all_expenses_and_ignores_other_types(): void
    {
        $user = $this->user();
        $other = $this->user('other@example.com');

        $food = $this->category($user, 'Food');
        $salary = $this->category($user, 'Salary', 'income');
        $otherFood = $this->category($other, 'Food');

        $this->expense($user, $food, 30000, '2026-11-05');
        $this->expense($user, null, 20000, '2026-11-06');
        $this->expense($user, $food, 90000, '2026-10-31');
        $this->income($user, $salary, 500000, '2026-11-07');

        $goal = $user->savingsGoals()->create([
            'name' => 'Emergency',
            'target_amount' => 1000000,
        ]);
        $this->saving($user, $goal, 'deposit', 100000, '2026-11-08');

        $this->expense($other, $otherFood, 70000, '2026-11-09');

        $this->budget($user, ['amount_limit' => 1000000]);

        $group = $this->group($this->overview($user), '2026-11-01_2026-11-30');

        $this->assertSame('50000', $group['summary']['total_spent']);
        $this->assertSame(2, $group['summary']['transaction_count']);
        $this->assertSame('950000', $group['summary']['remaining']);
    }

    public function test_category_only_group_sums_only_budgeted_categories(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');
        $transport = $this->category($user, 'Transport');

        $this->expense($user, $food, 30000, '2026-11-05');
        $this->expense($user, $transport, 80000, '2026-11-06');
        $this->expense($user, null, 10000, '2026-11-07');

        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_limit' => 100000,
            'name' => 'Food',
        ]);

        $group = $this->group($this->overview($user), '2026-11-01_2026-11-30');

        $this->assertSame('category', $group['scope']['used']);
        $this->assertSame('30000', $group['summary']['total_spent']);
        $this->assertSame(1, $group['summary']['transaction_count']);
        $this->assertSame('100000', $group['summary']['total_budget']);

        $this->assertCount(1, $group['distribution']['expense']['items']);
        $this->assertSame('30000', $group['distribution']['expense']['items'][0]['amount']);
    }

    public function test_trend_metrics_for_running_period(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->expense($user, $food, 210000, '2026-11-10');
        $this->budget($user, ['amount_limit' => 300000]);

        $group = $this->group($this->overview($user), '2026-11-01_2026-11-30');

        $this->assertSame(30, $group['period']['total_days']);
        $this->assertSame(21, $group['period']['elapsed_days']);
        $this->assertSame(9, $group['period']['remaining_days']);
        $this->assertSame('10000', $group['trend']['average_daily_expense']);
        $this->assertSame('300000', $group['trend']['projected_expense']);
        $this->assertSame('210000', $group['trend']['actual_total_expense']);
        $this->assertSame('210000', $group['trend']['ideal_total_expense']);
        $this->assertSame('0', $group['trend']['variance_amount']);
        $this->assertCount(
            30,
            $group['trend']['series']['labels']
        );

        $this->assertCount(
            30,
            $group['trend']['series']['ideal']
        );

        // Tambahkan empat assertion berikut di sini.
        $this->assertSame(
            0,
            $group['trend']['series']['actual'][8]
        );

        $this->assertSame(
            210000,
            $group['trend']['series']['actual'][9]
        );

        $this->assertSame(
            210000,
            $group['trend']['series']['actual'][20]
        );

        $this->assertNull(
            $group['trend']['series']['actual'][21]
        );
    }

    public function test_future_period_has_zero_elapsed_without_division_by_zero(): void
    {
        $user = $this->user();

        $this->budget($user, [
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ]);

        $group = $this->group($this->overview($user), '2026-12-01_2026-12-31');

        $this->assertSame(0, $group['period']['elapsed_days']);
        $this->assertSame(31, $group['period']['remaining_days']);
        $this->assertSame('0', $group['trend']['average_daily_expense']);
        $this->assertSame('0', $group['trend']['projected_expense']);
        $this->assertSame('0', $group['trend']['ideal_total_expense']);
        $this->assertSame([], array_values(array_filter(
            $group['trend']['series']['actual'],
            fn ($value) => $value !== null
        )));
    }

    public function test_past_period_is_fully_elapsed(): void
    {
        $user = $this->user();

        $this->budget($user, [
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
        ]);

        $group = $this->group($this->overview($user), '2026-10-01_2026-10-31');

        $this->assertSame(31, $group['period']['elapsed_days']);
        $this->assertSame(0, $group['period']['remaining_days']);
    }

    public function test_default_period_selection_is_deterministic(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');
        $transport = $this->category($user, 'Transport');

        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'name' => 'Food November',
        ]);
        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $transport->id,
            'name' => 'Transport Longer',
            'period_end' => '2026-12-15',
        ]);

        $data = $this->overview($user);

        // Dua kelompok kategori mencakup hari ini; yang berakhir paling akhir dipilih.
        $this->assertSame('2026-11-01_2026-12-15', $data['selected_period_key']);

        $this->budget($user, ['amount_limit' => 1000000]);

        // Overall selalu diutamakan meskipun periodenya lebih pendek.
        $this->assertSame(
            '2026-11-01_2026-11-30',
            $this->overview($user)['selected_period_key']
        );
    }

    public function test_period_groups_do_not_mix_transactions(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->expense($user, $food, 10000, '2026-11-10');
        $this->expense($user, $food, 25000, '2026-10-10');

        $this->budget($user, ['amount_limit' => 100000]);
        $this->budget($user, [
            'amount_limit' => 200000,
            'name' => 'October',
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
        ]);

        $data = $this->overview($user);

        $this->assertSame(
            '10000',
            $this->group($data, '2026-11-01_2026-11-30')['summary']['total_spent']
        );
        $this->assertSame(
            '25000',
            $this->group($data, '2026-10-01_2026-10-31')['summary']['total_spent']
        );
    }

    public function test_overview_only_returns_authenticated_users_budgets(): void
    {
        $owner = $this->user('owner@example.com');
        $other = $this->user('other@example.com');

        $this->budget($owner);
        $this->budget($other, [
            'name' => 'Other',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
        ]);

        $data = $this->overview($owner);

        $this->assertCount(1, $data['period_groups']);
        $this->assertSame('2026-11-01_2026-11-30', $data['period_groups'][0]['period_key']);
    }

    public function test_empty_state_returns_200_without_budgets(): void
    {
        $data = $this->overview($this->user());

        $this->assertSame([], $data['period_groups']);
        $this->assertNull($data['selected_period_key']);
        $this->assertSame('0', $data['fallback_distribution']['expense']['total']);
    }

    public function test_fallback_distribution_includes_transactions_without_budgets(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->expense($user, $food, 25000, '2026-11-10');

        $data = $this->overview($user);

        $this->assertSame([], $data['period_groups']);
        $this->assertSame('25000', $data['fallback_distribution']['expense']['total']);
        $this->assertSame(
            'Food',
            $data['fallback_distribution']['expense']['items'][0]['name']
        );
    }

    public function test_uncategorized_expense_has_its_own_distribution_bucket(): void
    {
        $user = $this->user();

        $this->expense($user, null, 20000, '2026-11-10');
        $this->budget($user, ['amount_limit' => 100000]);

        $items = $this->group(
            $this->overview($user),
            '2026-11-01_2026-11-30'
        )['distribution']['expense']['items'];

        $this->assertCount(1, $items);
        $this->assertNull($items[0]['category_id']);
        $this->assertSame('Tanpa Kategori', $items[0]['name']);
        $this->assertSame('20000', $items[0]['amount']);
    }

    public function test_category_over_limit_is_flagged(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->expense($user, $food, 150000, '2026-11-10');
        $this->budget($user, [
            'scope' => 'category',
            'category_id' => $food->id,
            'amount_limit' => 100000,
            'name' => 'Food',
        ]);

        $group = $this->group($this->overview($user), '2026-11-01_2026-11-30');

        $this->assertSame('over', $group['categories']['items'][0]['status']);
        $this->assertSame(150, $group['categories']['items'][0]['usage_percentage']);

        $messages = array_column($group['trend']['insights'], 'message');
        $this->assertContains('1 kategori sudah melebihi batas anggaran.', $messages);
    }

    public function test_expense_on_period_end_is_counted(): void
    {
        $user = $this->user();
        $food = $this->category($user, 'Food');

        $this->expense($user, $food, 15000, '2026-10-31');
        $this->budget($user, [
            'amount_limit' => 100000,
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
        ]);

        $group = $this->group($this->overview($user), '2026-10-01_2026-10-31');

        $this->assertSame('15000', $group['summary']['total_spent']);
    }

    private function overview(User $user): array
    {
        return $this->actingAs($user)
            ->getJson('/api/budgets/overview')
            ->assertOk()
            ->json('data');
    }

    private function group(array $data, string $periodKey): array
    {
        foreach ($data['period_groups'] as $group) {
            if ($group['period_key'] === $periodKey) {
                return $group;
            }
        }

        $this->fail("Period group {$periodKey} not found.");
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
        string $name = 'Food',
        string $type = 'expense'
    ): Category {
        return $user->categories()->create([
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]);
    }

    private function expense(
        User $user,
        ?Category $category,
        int $amount,
        string $date
    ) {
        return app(TransactionService::class)->create($user, [
            'type' => 'expense',
            'category_id' => $category?->id,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Test expense',
        ]);
    }

    private function income(
        User $user,
        Category $category,
        int $amount,
        string $date
    ) {
        return app(TransactionService::class)->create($user, [
            'type' => 'income',
            'category_id' => $category->id,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Test income',
        ]);
    }

    private function saving(
        User $user,
        $goal,
        string $action,
        int $amount,
        string $date
    ) {
        return app(TransactionService::class)->create($user, [
            'type' => 'saving',
            'savings_goal_id' => $goal->id,
            'saving_action' => $action,
            'amount' => $amount,
            'transaction_date' => $date,
            'description' => 'Test saving',
        ]);
    }

    private function budget(User $user, array $overrides = []): Budget
    {
        return app(BudgetService::class)->create($user, array_merge([
            'scope' => 'overall',
            'name' => 'Monthly',
            'amount_limit' => 100000,
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
        ], $overrides));
    }
}
