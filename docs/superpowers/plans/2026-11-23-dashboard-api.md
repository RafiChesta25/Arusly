# Dashboard API v1.0 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Implement `GET /api/dashboard` exactly as the finalized Dashboard API Contract v1.0.

**Architecture:** One authenticated controller endpoint. `DashboardService` owns every query and calculation and returns `['data' => ..., 'meta' => ...]`; `DashboardResource` serializes only the inner `data`; the controller attaches `meta` and the `no-store, private` cache header. No balances or progress are persisted.

**Tech Stack:** Laravel 13, Sanctum, PHPUnit 12, CarbonImmutable, MySQL 8 in production, SQLite in-memory for tests.

**Spec:** Dashboard API Contract v1.0 (user-supplied, sections 1–14). The exact values it pins are repeated in each task's tests.

## Global Constraints

- Auth: `auth:sanctum` only; identity always `$request->user()`; never accept `user_id` input.
- Timezone for all "today"/week/month boundaries: `Asia/Jakarta`, computed with `CarbonImmutable::now('Asia/Jakarta')->startOfDay()`. Do not change `config/app.php` timezone.
- All money values in JSON are integer-Rupiah **strings** (`(string) $int`). Percentages are numbers rounded with `round($x, 2)`.
- `change_percent` is `null` when the baseline is `0`; `comparison_status` is `'no_baseline'` in that case, otherwise `'available'`.
- `trend` is derived from `change_amount`: `> 0` increased, `< 0` decreased, `0` unchanged.
- Saving transactions never count as income or expense.
- Response header: `Cache-Control: no-store, private`.
- Tests run from `backend/`: `php artisan test`.
- This workspace is **not** a git repository. Skip the commit steps unless the user initializes git first.

## Review Focus

- **Month-end comparison date** (Mar 31 → Feb 28/29): `subMonthNoOverflow()` must clamp, never roll into March.
- **Future-dated transactions**: excluded from balances and summaries as of today; must not appear in "latest transactions" ahead of today's rows? (Spec orders by date only — a future row sorts first. Keep spec behavior, pin it.)
- **Zero baseline**: percent `null`, status `no_baseline`, trend still meaningful.
- **Saving-only user**: zero balances, savings > 0, available balance negative; chart buckets all zero.
- **Jakarta midnight boundary**: a transaction dated "today" in Jakarta is included even when the server clock is UTC.

---

### Task 1: Route, request validation, controller, resource, service scaffold, balances

**Files:**
- Create: `backend/app/Http/Requests/DashboardRequest.php`
- Create: `backend/app/Http/Controllers/Api/DashboardController.php`
- Create: `backend/app/Http/Resources/DashboardResource.php`
- Create: `backend/app/Services/DashboardService.php`
- Modify: `backend/routes/api.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- `DashboardService::build(User $user, string $chartPeriod): array` → `['data' => array, 'meta' => array]`. Tasks 2–7 add keys inside `data`.
- `DashboardRequest::validated('chart_period')` returns `?string`; controller defaults to `'7d'`.
- Response shape after Task 1: `data.user.name`, `data.balances.{total_balance,savings_balance,available_balance,currency,comparison}`, `meta.{timezone,today,chart_period}`.

- [ ] **Step 1: Write the failing tests**

Create `DashboardApiTest.php` (`use RefreshDatabase;`) with helpers `user()`, `category(User,$name,$type)`, `tx(User,...)` that insert through the models (`$user->transactions()->create([...])`, valid type combinations per migration CHECK).

```php
public function test_guest_gets_401(): void
{
    $this->getJson('/api/dashboard')->assertUnauthorized();
}

public function test_invalid_chart_period_gets_422(): void
{
    $user = $this->user();
    $this->actingAs($user)->getJson('/api/dashboard?chart_period=90d')
        ->assertStatus(422)->assertJsonValidationErrors('chart_period');
}

public function test_new_user_gets_zero_balances(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();

    $response = $this->actingAs($user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.user.name', $user->name)
        ->assertJsonPath('data.balances.total_balance.amount', '0')
        ->assertJsonPath('data.balances.total_balance.previous_amount', '0')
        ->assertJsonPath('data.balances.total_balance.change_amount', '0')
        ->assertJsonPath('data.balances.total_balance.change_percent', null)
        ->assertJsonPath('data.balances.total_balance.trend', 'unchanged')
        ->assertJsonPath('data.balances.total_balance.comparison_status', 'no_baseline')
        ->assertJsonPath('data.balances.available_balance', '0')
        ->assertJsonPath('data.balances.currency', 'IDR')
        ->assertJsonPath('data.balances.comparison.current_as_of_date', '2026-11-23')
        ->assertJsonPath('data.balances.comparison.previous_as_of_date', '2026-10-23')
        ->assertJsonPath('meta.timezone', 'Asia/Jakarta')
        ->assertJsonPath('meta.today', '2026-11-23')
        ->assertJsonPath('meta.chart_period', '7d');
}

public function test_balances_compare_cumulative_totals_with_previous_month(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $income = $this->category($user, 'Salary', 'income');
    $expense = $this->category($user, 'Food', 'expense');

    // Previous cumulative: income 1,000,000 - expense 100,000 = 900,000
    $this->tx($user, 'income', $income, 1000000, '2026-10-05');
    $this->tx($user, 'expense', $expense, 100000, '2026-10-20');
    // Current month additions: +200,000 income, +50,000 expense
    $this->tx($user, 'income', $income, 200000, '2026-11-02');
    $this->tx($user, 'expense', $expense, 50000, '2026-11-23');

    $response = $this->actingAs($user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('data.balances.total_balance.amount', '1050000')
        ->assertJsonPath('data.balances.total_balance.previous_amount', '900000')
        ->assertJsonPath('data.balances.total_balance.change_amount', '150000')
        ->assertJsonPath('data.balances.total_balance.change_percent', 16.67)
        ->assertJsonPath('data.balances.total_balance.trend', 'increased')
        ->assertJsonPath('data.balances.total_balance.comparison_status', 'available');
}
```

Also add `test_saving_only_user_has_zero_income_and_negative_available_balance` (income 0, deposit 300000 → savings 300000, available −300000; impossible through the service but allowed by raw inserts, so this pins the math) and `test_transaction_after_today_is_excluded_from_balances`.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=DashboardApiTest`
Expected: FAIL — 404 / class not found.

- [ ] **Step 3: Implement**

`DashboardRequest`:
```php
public function rules(): array
{
    return ['chart_period' => ['nullable', 'in:7d,30d,1y']];
}
```

`DashboardService` scaffold:
```php
private const TZ = 'Asia/Jakarta';

public function build(User $user, string $chartPeriod): array
{
    $today = CarbonImmutable::now(self::TZ)->startOfDay();
    $previousAsOf = $today->subMonthNoOverflow();

    $totalBalance = $this->cumulative($user, $today);
    $previousTotal = $this->cumulative($user, $previousAsOf);
    $savings = $this->cumulativeSavings($user, $today);
    $previousSavings = $this->cumulativeSavings($user, $previousAsOf);

    return [
        'data' => [
            'user' => ['name' => $user->name],
            'balances' => [
                'total_balance' => $this->comparison($totalBalance, $previousTotal),
                'savings_balance' => $this->comparison($savings, $previousSavings),
                'available_balance' => (string) ($totalBalance - $savings),
                'currency' => 'IDR',
                'comparison' => [
                    'current_as_of_date' => $today->toDateString(),
                    'previous_as_of_date' => $previousAsOf->toDateString(),
                ],
            ],
        ],
        'meta' => [
            'timezone' => self::TZ,
            'today' => $today->toDateString(),
            'chart_period' => $chartPeriod,
        ],
    ];
}

private function comparison(int $current, int $previous): array
{
    $change = $current - $previous;
    return [
        'amount' => (string) $current,
        'previous_amount' => (string) $previous,
        'change_amount' => (string) $change,
        'change_percent' => $previous === 0 ? null : round($change / $previous * 100, 2),
        'trend' => $change > 0 ? 'increased' : ($change < 0 ? 'decreased' : 'unchanged'),
        'comparison_status' => $previous === 0 ? 'no_baseline' : 'available',
    ];
}
```

`cumulative()`: one `DB::table('transactions')` aggregate where `user_id`, `transaction_date <= $asOf->toDateString()`, returning income − expense. `cumulativeSavings()`: same with deposit − withdrawal. Use `selectRaw` with `COALESCE(SUM(CASE WHEN ...), 0)` like `TransactionService::totals()`.

`DashboardController::index(DashboardRequest $request, DashboardService $service): JsonResponse`:
```php
$payload = $service->build($request->user(), $request->validated('chart_period') ?? '7d');
return (new DashboardResource($payload['data']))
    ->additional(['meta' => $payload['meta']])
    ->response()
    ->header('Cache-Control', 'no-store, private');
```

`DashboardResource::toArray()` returns `$this->resource`.

Route in `routes/api.php` (outside the `auth` prefix group):
```php
Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('auth:sanctum');
```

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Http/Requests/DashboardRequest.php backend/app/Http/Controllers/Api/DashboardController.php backend/app/Http/Resources/DashboardResource.php backend/app/Services/DashboardService.php backend/routes/api.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add endpoint with balances"
```

---

### Task 2: Monthly summary (current month vs equivalent days of previous month)

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.monthly_summary.{period,comparison_period,income,expense}`; `income`/`expense` use the same `comparison()` shape as Task 1.

- [ ] **Step 1: Write the failing tests**

```php
public function test_monthly_summary_uses_equivalent_previous_period(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $income = $this->category($user, 'Salary', 'income');
    $expense = $this->category($user, 'Food', 'expense');

    $this->tx($user, 'income', $income, 3000000, '2026-11-01');
    $this->tx($user, 'income', $income, 500000, '2026-11-23');
    $this->tx($user, 'expense', $expense, 1000000, '2026-11-10');
    $this->tx($user, 'expense', $expense, 20000, '2026-11-24'); // after today: excluded
    $this->tx($user, 'income', $income, 1000000, '2026-10-01');
    $this->tx($user, 'income', $income, 2000000, '2026-10-23');
    $this->tx($user, 'income', $income, 999999, '2026-10-24'); // after equivalent day: excluded
    $this->tx($user, 'expense', $expense, 1100000, '2026-10-15');

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.monthly_summary.period.start_date', '2026-11-01')
        ->assertJsonPath('data.monthly_summary.period.end_date', '2026-11-23')
        ->assertJsonPath('data.monthly_summary.comparison_period.start_date', '2026-10-01')
        ->assertJsonPath('data.monthly_summary.comparison_period.end_date', '2026-10-23')
        ->assertJsonPath('data.monthly_summary.income.amount', '3500000')
        ->assertJsonPath('data.monthly_summary.income.previous_amount', '3000000')
        ->assertJsonPath('data.monthly_summary.income.change_percent', 16.67)
        ->assertJsonPath('data.monthly_summary.expense.amount', '1000000')
        ->assertJsonPath('data.monthly_summary.expense.previous_amount', '1100000')
        ->assertJsonPath('data.monthly_summary.expense.change_percent', -9.09);
}
```

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_monthly_summary_uses_equivalent_previous_period`
Expected: FAIL — missing key.

- [ ] **Step 3: Implement**

In `build()`, compute `$monthStart = $today->startOfMonth()`, `$previousStart = $previousAsOf->startOfMonth()`. Sum income and expense separately for `[$monthStart, $today]` and `[$previousStart, $previousAsOf]`, then reuse `comparison()`. Add the key between `balances` and the end of `data`.

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add monthly summary"
```

---

### Task 3: Chart buckets

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.chart.{period,interval,from,to,series[]}`; each series item is `{period, income, expense}` with money strings. Daily labels `Y-m-d`, monthly labels `Y-m`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_chart_7d_has_seven_daily_buckets_including_empty_days(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $income = $this->category($user, 'Salary', 'income');
    $expense = $this->category($user, 'Food', 'expense');
    $this->tx($user, 'income', $income, 500000, '2026-11-17');
    $this->tx($user, 'expense', $expense, 200000, '2026-11-23');

    $response = $this->actingAs($user)->getJson('/api/dashboard?chart_period=7d');

    $response->assertOk()
        ->assertJsonPath('data.chart.period', '7d')
        ->assertJsonPath('data.chart.interval', 'day')
        ->assertJsonPath('data.chart.from', '2026-11-17')
        ->assertJsonPath('data.chart.to', '2026-11-23')
        ->assertJsonCount(7, 'data.chart.series')
        ->assertJsonPath('data.chart.series.0.period', '2026-11-17')
        ->assertJsonPath('data.chart.series.0.income', '500000')
        ->assertJsonPath('data.chart.series.0.expense', '0')
        ->assertJsonPath('data.chart.series.6.period', '2026-11-23')
        ->assertJsonPath('data.chart.series.6.income', '0')
        ->assertJsonPath('data.chart.series.6.expense', '200000');
}

public function test_chart_30d_has_thirty_buckets_and_1y_has_twelve_months(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();

    $this->actingAs($user)->getJson('/api/dashboard?chart_period=30d')
        ->assertJsonPath('data.chart.interval', 'day')
        ->assertJsonPath('data.chart.from', '2026-10-25')
        ->assertJsonCount(30, 'data.chart.series');

    $this->actingAs($user)->getJson('/api/dashboard?chart_period=1y')
        ->assertJsonPath('data.chart.interval', 'month')
        ->assertJsonPath('data.chart.from', '2025-12-01')
        ->assertJsonPath('data.chart.series.0.period', '2025-12')
        ->assertJsonPath('data.chart.series.11.period', '2026-11')
        ->assertJsonCount(12, 'data.chart.series');
}
```

Add `test_saving_transactions_are_absent_from_chart`.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_chart_7d_has_seven_daily_buckets_including_empty_days`
Expected: FAIL — missing `data.chart`.

- [ ] **Step 3: Implement**

Compute from/to per period (`7d`: `$today->subDays(6)`; `30d`: `$today->subDays(29)`; `1y`: `$today->startOfMonth()->subMonths(11)`). Fetch `type`, `transaction_date`, `amount` for `income`/`expense` rows with `transaction_date` between from and to, then bucket in PHP: key `Y-m-d` for day interval, `substr($date, 0, 7)` for month. Pre-fill every bucket with `['period' => $key, 'income' => '0', 'expense' => '0']`, then add amounts, then cast with `(string)`. Daily bucket list: loop `from`..`to` with `->addDay()`; monthly: loop 12 with `->addMonth()` on a month start.

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add chart buckets"
```

---

### Task 4: Expense breakdown (month to date)

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.expense_breakdown.{period,total_amount,categories[]}`; category item `{category_id,name,amount,percentage}`. Order: amount desc, then `category_id` asc.

- [ ] **Step 1: Write the failing tests**

```php
public function test_expense_breakdown_groups_month_to_date_expenses(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $food = $this->category($user, 'Food', 'expense');
    $transport = $this->category($user, 'Transport', 'expense');
    $old = $this->category($user, 'Old', 'expense', false);

    $this->tx($user, 'expense', $food, 380000, '2026-11-02');
    $this->tx($user, 'expense', $transport, 204000, '2026-11-05');
    $this->tx($user, 'expense', $old, 400000, '2026-11-06');
    $this->tx($user, 'expense', $food, 999000, '2026-10-31'); // previous month: excluded

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.expense_breakdown.period', 'month_to_date')
        ->assertJsonPath('data.expense_breakdown.total_amount', '984000')
        ->assertJsonCount(3, 'data.expense_breakdown.categories')
        ->assertJsonPath('data.expense_breakdown.categories.0.name', 'Old')
        ->assertJsonPath('data.expense_breakdown.categories.0.amount', '400000')
        ->assertJsonPath('data.expense_breakdown.categories.0.percentage', 40.65)
        ->assertJsonPath('data.expense_breakdown.categories.1.name', 'Food')
        ->assertJsonPath('data.expense_breakdown.categories.1.percentage', 38.62)
        ->assertJsonPath('data.expense_breakdown.categories.2.name', 'Transport')
        ->assertJsonPath('data.expense_breakdown.categories.2.percentage', 20.73);
}

public function test_expense_breakdown_is_empty_without_expenses(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.expense_breakdown.total_amount', '0')
        ->assertJsonPath('data.expense_breakdown.categories', []);
}
```

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_expense_breakdown_groups_month_to_date_expenses`
Expected: FAIL.

- [ ] **Step 3: Implement**

One query: `transactions` joined to `categories` on `categories.id`, filtered `transactions.user_id`, `type = 'expense'`, `transaction_date` between month start and today, grouped by `categories.id`, `categories.name`, `SUM(transactions.amount)`. Percentage = `round($amount / $total * 100, 2)` when total > 0. Do not filter `categories.is_active`.

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add expense breakdown"
```

---

### Task 5: Recent transactions

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.recent_transactions[]` items: `{id, transaction_date, type, saving_action, description, amount, category, savings_goal}`; `category` = `{id,name}` or `null`; `savings_goal` = `{id,name}` or `null`.

- [ ] **Step 1: Write the failing test**

```php
public function test_recent_transactions_order_and_shape_cover_all_types(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $income = $this->category($user, 'Salary', 'income');
    $expense = $this->category($user, 'Food', 'expense');
    $goal = $user->savingsGoals()->create(['name' => 'Laptop', 'target_amount' => 6000000, 'status' => 'active']);

    $older = $this->tx($user, 'expense', $expense, 28000, '2026-11-22', ['description' => 'Makan siang']);
    $sameDayA = $this->tx($user, 'saving', null, 500000, '2026-11-23', ['savings_goal_id' => $goal->id, 'saving_action' => 'deposit', 'description' => 'Setoran']);
    $sameDayB = $this->tx($user, 'income', $income, 750000, '2026-11-23', ['description' => 'Gaji']);

    $response = $this->actingAs($user)->getJson('/api/dashboard');

    $response->assertOk()->assertJsonCount(3, 'data.recent_transactions')
        ->assertJsonPath('data.recent_transactions.0.id', $sameDayB->id) // same date, higher id first
        ->assertJsonPath('data.recent_transactions.0.type', 'income')
        ->assertJsonPath('data.recent_transactions.0.saving_action', null)
        ->assertJsonPath('data.recent_transactions.0.category.name', 'Salary')
        ->assertJsonPath('data.recent_transactions.0.savings_goal', null)
        ->assertJsonPath('data.recent_transactions.1.id', $sameDayA->id)
        ->assertJsonPath('data.recent_transactions.1.type', 'saving')
        ->assertJsonPath('data.recent_transactions.1.saving_action', 'deposit')
        ->assertJsonPath('data.recent_transactions.1.category', null)
        ->assertJsonPath('data.recent_transactions.1.savings_goal.name', 'Laptop')
        ->assertJsonPath('data.recent_transactions.2.id', $older->id);
}
```

Add `test_recent_transactions_are_limited_to_five`.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_recent_transactions_order_and_shape_cover_all_types`
Expected: FAIL.

- [ ] **Step 3: Implement**

`$user->transactions()->with(['category:id,name', 'savingsGoal:id,name'])->orderByDesc('transaction_date')->orderByDesc('id')->limit(5)->get()`, then map to the fixed shape (explicit keys, `amount` cast to string, `transaction_date->toDateString()`).

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add recent transactions"
```

---

### Task 6: Savings goal selection and progress

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.savings_goal` = `{id,name,target_amount,accumulated_amount,remaining_amount,progress_percentage,deadline}` or `null`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_savings_goal_uses_earliest_deadline_with_nulls_last(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $user->savingsGoals()->create(['name' => 'No deadline', 'target_amount' => 1000000, 'deadline' => null, 'status' => 'active']);
    $user->savingsGoals()->create(['name' => 'Paused sooner', 'target_amount' => 1000000, 'deadline' => '2026-11-01', 'status' => 'paused']);
    $chosen = $user->savingsGoals()->create(['name' => 'Laptop', 'target_amount' => 6000000, 'deadline' => '2027-03-01', 'status' => 'active']);
    $this->tx($user, 'saving', null, 3000000, '2026-11-10', ['savings_goal_id' => $chosen->id, 'saving_action' => 'deposit']);
    $this->tx($user, 'saving', null, 500000, '2026-11-11', ['savings_goal_id' => $chosen->id, 'saving_action' => 'withdrawal']);

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.savings_goal.name', 'Laptop')
        ->assertJsonPath('data.savings_goal.target_amount', '6000000')
        ->assertJsonPath('data.savings_goal.accumulated_amount', '2500000')
        ->assertJsonPath('data.savings_goal.remaining_amount', '3500000')
        ->assertJsonPath('data.savings_goal.progress_percentage', 41.67)
        ->assertJsonPath('data.savings_goal.deadline', '2027-03-01');
}

public function test_savings_goal_is_null_without_active_goal(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $user->savingsGoals()->create(['name' => 'Archived', 'target_amount' => 1000000, 'status' => 'archived']);

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.savings_goal', null);
}
```

Add `test_savings_goal_progress_is_not_capped_at_100` and `test_overdue_active_goal_still_selected`.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_savings_goal_uses_earliest_deadline_with_nulls_last`
Expected: FAIL.

- [ ] **Step 3: Implement**

Select `$user->savingsGoals()->where('status', 'active')->orderByRaw('deadline IS NULL')->orderBy('deadline')->orderBy('id')->first()` (portable null-last on MySQL and SQLite). Accumulated = one aggregate over that goal's saving transactions: deposit sum − withdrawal sum. `remaining = max(target - accumulated, 0)`; `progress = round(accumulated / target * 100, 2)` (target > 0 enforced by DB).

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add savings goal card"
```

---

### Task 7: Insight of the day

**Files:**
- Modify: `backend/app/Services/DashboardService.php`
- Test: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Produces `data.insight` or `null`; non-null shape: `{type,message,category:{id,name},current_amount,previous_amount,change_amount,change_percent,period:{start_date,end_date},comparison_period:{start_date,end_date}}`.

- [ ] **Step 1: Write the failing tests**

```php
public function test_insight_picks_largest_expense_increase_over_previous_week(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta')); // Monday
    $user = $this->user();
    $fun = $this->category($user, 'Hiburan', 'expense');
    $food = $this->category($user, 'Food', 'expense');

    // Previous week: Mon 2026-11-16 .. Sun 2026-11-22
    $this->tx($user, 'expense', $fun, 200000, '2026-11-16');
    $this->tx($user, 'expense', $food, 100000, '2026-11-16');
    // Current week: Mon 2026-11-23 .. today
    $this->tx($user, 'expense', $fun, 240000, '2026-11-23');
    $this->tx($user, 'expense', $food, 150000, '2026-11-23');

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.insight.type', 'expense_category_increase')
        ->assertJsonPath('data.insight.message', 'Pengeluaran kategori Hiburan meningkat 20% dibandingkan minggu lalu.')
        ->assertJsonPath('data.insight.category.name', 'Hiburan')
        ->assertJsonPath('data.insight.current_amount', '240000')
        ->assertJsonPath('data.insight.previous_amount', '200000')
        ->assertJsonPath('data.insight.change_amount', '40000')
        ->assertJsonPath('data.insight.change_percent', 20.0)
        ->assertJsonPath('data.insight.period.start_date', '2026-11-23')
        ->assertJsonPath('data.insight.period.end_date', '2026-11-23')
        ->assertJsonPath('data.insight.comparison_period.start_date', '2026-11-16')
        ->assertJsonPath('data.insight.comparison_period.end_date', '2026-11-16');
}

public function test_insight_is_null_without_increase_or_baseline(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $user = $this->user();
    $food = $this->category($user, 'Food', 'expense');
    $this->tx($user, 'expense', $food, 100000, '2026-11-23'); // no previous-week baseline

    $this->actingAs($user)->getJson('/api/dashboard')->assertOk()
        ->assertJsonPath('data.insight', null);
}
```

Add `test_insight_message_trims_trailing_percent_decimals` (e.g. 20.50% → `20.5%`) and a mid-week test pinning `period.start_date` to Monday and `comparison_period.end_date` to the same weekday last week.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter=test_insight_picks_largest_expense_increase_over_previous_week`
Expected: FAIL.

- [ ] **Step 3: Implement**

`$weekStart = $today->startOfWeek(CarbonInterface::MONDAY)`; `$previousStart = $weekStart->subDays(7)`; `$previousEnd = $today->subDays(7)`. Two grouped expense queries per category for `[$weekStart, $today]` and `[$previousStart, $previousEnd]`. Candidate requires `previous > 0 && current > previous`. Pick max `current - previous`, tie-break lowest `category_id`. Percent `round(change / previous * 100, 2)`. Message: `"Pengeluaran kategori {$name} meningkat {$this->percentLabel($percent)}% dibandingkan minggu lalu."` where `percentLabel` = `rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.')`.

- [ ] **Step 4: Run tests, expect pass**

Run: `php artisan test --filter=DashboardApiTest`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add backend/app/Services/DashboardService.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "feat(dashboard): add weekly insight"
```

---

### Task 8: Month-end clamp, isolation, and full acceptance pass

**Files:**
- Create: `backend/tests/Feature/Dashboard/DashboardServiceTest.php`
- Modify: `backend/tests/Feature/Dashboard/DashboardApiTest.php`

**Interfaces:**
- Consumes `DashboardService::build()` from Tasks 1–7.

- [ ] **Step 1: Write the failing tests**

`DashboardServiceTest` (direct service call, no HTTP):
```php
public function test_month_end_comparison_clamps_to_last_day_of_previous_month(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-03-31 10:00', 'Asia/Jakarta'));
    $user = $this->user();

    $payload = app(DashboardService::class)->build($user, '7d');

    $this->assertSame('2026-03-31', $payload['meta']['today']);
    $this->assertSame('2026-02-28', $payload['data']['balances']['comparison']['previous_as_of_date']);
    $this->assertSame('2026-02-28', $payload['data']['monthly_summary']['comparison_period']['end_date']);
}
```

`DashboardApiTest` additions:
```php
public function test_dashboard_never_leaks_another_users_data(): void
{
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:00', 'Asia/Jakarta'));
    $owner = $this->user('owner@example.com');
    $intruder = $this->user('intruder@example.com');
    $ownerCategory = $this->category($owner, 'Owner Food', 'expense');
    $this->tx($owner, 'expense', $ownerCategory, 500000, '2026-11-20');
    $ownerGoal = $owner->savingsGoals()->create(['name' => 'Owner Goal', 'target_amount' => 1000000, 'deadline' => '2027-01-01', 'status' => 'active']);
    $this->tx($owner, 'saving', null, 100000, '2026-11-20', ['savings_goal_id' => $ownerGoal->id, 'saving_action' => 'deposit']);

    $response = $this->actingAs($intruder)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('data.balances.total_balance.amount', '0')
        ->assertJsonPath('data.expense_breakdown.total_amount', '0')
        ->assertJsonPath('data.expense_breakdown.categories', [])
        ->assertJsonPath('data.recent_transactions', [])
        ->assertJsonPath('data.savings_goal', null)
        ->assertJsonPath('data.insight', null);
    $this->assertStringNotContainsString('Owner', $response->getContent());
}
```

Add `test_transaction_dated_today_is_included_at_jakarta_midnight` using `travelTo('2026-11-23 00:30', 'Asia/Jakarta')` and a transaction dated `2026-11-23`.

- [ ] **Step 2: Run tests, expect failure**

Run: `php artisan test --filter='test_month_end_comparison_clamps_to_last_day_of_previous_month|test_dashboard_never_leaks_another_users_data'`
Expected: FAIL for the month-end clamp (bug if `subMonth` was used), PASS for isolation.

- [ ] **Step 3: Fix**

If the clamp fails, replace `subMonth()` with `subMonthNoOverflow()` in the service. No other production change expected.

- [ ] **Step 4: Full suite**

Run: `php artisan test`
Expected: all tests PASS, no new failures in existing suites.

- [ ] **Step 5: Commit**

```bash
git add backend/tests/Feature/Dashboard/DashboardServiceTest.php backend/tests/Feature/Dashboard/DashboardApiTest.php
git commit -m "test(dashboard): cover month-end clamp and user isolation"
```

---

## Self-Review Notes

- Sections 1–11 are covered by Tasks 1–8; section 12 (out of scope) and section 13 (file layout) are respected verbatim.
- Saving exclusion is pinned in Tasks 2, 3, and 8; all three transaction types in recent transactions in Task 5; deadline ordering in Task 6; insight rules in Task 7.
- Money is always a string, percentages always `round(..., 2)`.
- `chart_period` defaults to `7d` in the controller, never in the request class.
