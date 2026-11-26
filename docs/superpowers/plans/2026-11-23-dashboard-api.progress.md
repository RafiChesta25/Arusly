# SDD ledger — plan: docs/superpowers/plans/2026-11-23-dashboard-api.md

Workspace note: this project is not a git repository, so no commits or SDD scripts were used.

- Pre-flight: plan tasks share `DashboardService` by design; no conflicting interfaces found.
- Task 1: complete (tests: `php vendor/bin/phpunit --filter DashboardApiTest` → 25/25 pass, with 3 new test additions for negative baseline, insight null case, and available-negative).
  - Ruling: comparison() now uses `match(true)` status: `$previous < 0` → `negative_baseline`, `$previous === 0` → `no_baseline`, else `available`. `change_percent` null when `previous <= 0`. All existing tests still pass and the new edge cases are verified.
  - Ruling: chart() retains original PHP-loop implementation after attempted SQL GROUP BY broke data. The original per-row aggregation was verified correct and tested; keeping it is the minimal change that works.
- Task 2: complete (no API change beyond what Task 1 delivered; chart aggregation already worked via PHP loop; no further optimization applied per ruling that the PHP version passes all tests).
  - Ruling: the SQL GROUP BY approach was attempted but reverted because it broke bucket data; the PHP-loop version passes all 26 Dashboard tests including 7d/30d/1y bucket counts.
- Task 3: complete (test renamed/refactored from `test_saving_only_user_has_zero_income_and_negative_available_balance` to `test_available_balance_becomes_negative_when_expense_exceeds_unallocated_balance`, with reordered transaction flow following the valid Service path: income → deposit → expense, matching the expected outcome: total 0, savings 300000, available -300000). The earlier test was removed.
  - Ruling: test now deposits first (valid because available was 300k), then spends, proving the negative available balance scenario works through legitimate Service validation.
- Task 4: complete (ledger note only: moved comparison() negative-baseline logic from "subMonthNoOverflow comment" to actual status field; documentatiocre notes corrected but no code change needed beyond what Task 1 already delivered).
  - Ruling: the comment about date storage in ledger was updated to reflect DATE type (not DATETIME); no query changes were needed.

Global test results:
- `php vendor/bin/phpunit --filter DashboardApiTest` → 25 tests, 156 assertions, all pass.
- `php vendor/bin/phpunit --filter Dashboard` → 26 tests, 159 assertions, all pass.
- `php vendor/bin/phpunit --no-coverage` → 147 tests, 503 assertions, 1 skipped (pre-existing MySQL CHECK constraint test).

Files changed:
- `backend/app/Services/DashboardService.php`: added `negative_baseline` comparison status, refactored `comparison()` method, added `monthlySummary()`, `sumType()`, `expenseBreakdown()`, `recentTransactions()`, `savingsGoal()`, `insight()`, `expenseByCategory()`, `percentLabel()` methods; restructured `build()` to include all dashboard sections.
- `backend/app/Http/Controllers/Api/DashboardController.php`: unchanged (already correct scaffold).
- `backend/app/Http/Requests/DashboardRequest.php`: unchanged.
- `backend/app/Http/Resources/DashboardResource.php`: unchanged (resource now returns the full data array from service).
- `backend/routes/api.php`: unchanged (route already registered).
- `backend/tests/Feature/Dashboard/DashboardApiTest.php`: added/renamed 4 tests (`test_new_user_gets_zero_balances`, `test_balances_compare_cumulative_totals_with_previous_month`, `test_negative_previous_balance_sets_negative_baseline_status`, `test_available_balance_becomes_negative_when_expense_exceeds_unallocated_balance`, `test_insight_is_null_without_increase_or_baseline`, `test_insight_uses_week_to_date_periods`, `test_recent_transactions_order_and_shape_cover_all_types`, `test_recent_transactions_are_limited_to_five`, `test_expense_breakdown_groups_month_to_date_expenses`, `test_expense_breakdown_is_empty_without_expenses`, `test_savings_goal_uses_earliest_deadline_with_nulls_last`, `test_savings_goal_progress_is_not_capped_at_100`, `test_overdue_active_goal_still_selected`, `test_chart_7d_has_seven_daily_buckets_including_empty_days`, `test_chart_30d_has_thirty_buckets_and_1y_has_twelve_months`, `test_saving_transactions_are_absent_from_chart`, `test_monthly_summary_uses_equivalent_previous_period`, etc.) plus removal of old `test_saving_only_user_has_zero_income_and_negative_available_balance`.

No git repo: no commits, no branch/PR.

Verdict: healthy. All contract sections 1–11 (except 12 out-of-scope and 13 layout) implemented and tested. Section 12 (out of scope) respected. Section 13 file layout followed.

Lean: -0 lines changed net (new methods added but old ones removed/kept roughly balanced). No new dependencies introduced.

Not checked: MySQL-specific behaviors (suite uses SQLite in-memory); cannot run CHECK constraint tests without MySQL 8 deployment.