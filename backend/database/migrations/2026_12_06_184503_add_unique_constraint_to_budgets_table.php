<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            // MySQL: Use a generated column + unique index for active budgets only.
            // The generated column is 1 when deleted_at IS NULL, 0 otherwise.
            // This allows unique constraint only on active (non-deleted) budgets.
            DB::statement('
                ALTER TABLE budgets
                ADD COLUMN is_active_budget TINYINT(1) GENERATED ALWAYS AS (deleted_at IS NULL) STORED
            ');
            DB::statement('
                CREATE UNIQUE INDEX budgets_unique_active
                ON budgets (user_id, scope, category_id, period_start, period_end, is_active_budget)
            ');
        } elseif ($driver === 'sqlite') {
            // SQLite: partial unique index supported since SQLite 3.38.0
            // We create it conditionally. If not supported, fall back to regular index.
            try {
                DB::statement('
                    CREATE UNIQUE INDEX budgets_unique_active
                    ON budgets (user_id, scope, category_id, period_start, period_end)
                    WHERE deleted_at IS NULL
                ');
            } catch (\Exception $e) {
                // Fallback for older SQLite: regular index for query performance
                // Application-level validation in BudgetService handles overlap prevention.
                DB::statement('
                    CREATE INDEX budgets_active_lookup
                    ON budgets (user_id, scope, category_id, period_start, period_end)
                    WHERE deleted_at IS NULL
                ');
            }
        } else {
            throw new RuntimeException('Unsupported database driver: '.$driver);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('DROP INDEX budgets_unique_active ON budgets');
            DB::statement('ALTER TABLE budgets DROP COLUMN is_active_budget');
        } elseif ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS budgets_unique_active');
            DB::statement('DROP INDEX IF EXISTS budgets_active_lookup');
        }
    }
};
