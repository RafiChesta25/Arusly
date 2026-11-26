
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE `transactions` DROP CHECK `transactions_type_combination_check`'
            );

            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                ADD CONSTRAINT `transactions_type_combination_check`
                CHECK (
                    (
                        `type` IN ('income', 'expense')
                        AND `savings_goal_id` IS NULL
                        AND `saving_action` IS NULL
                    )
                    OR
                    (
                        `type` = 'saving'
                        AND `category_id` IS NULL
                        AND `savings_goal_id` IS NOT NULL
                        AND `saving_action` IS NOT NULL
                        AND `saving_action` IN ('deposit', 'withdrawal')
                    )
                )
                SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_update');

            $this->createSqliteTriggers(true);
        } else {
            throw new RuntimeException(
                'Unsupported database driver: '.$driver
            );
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                'ALTER TABLE `transactions` DROP CHECK `transactions_type_combination_check`'
            );

            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                ADD CONSTRAINT `transactions_type_combination_check`
                CHECK (
                    (
                        `type` IN ('income', 'expense')
                        AND `category_id` IS NOT NULL
                        AND `savings_goal_id` IS NULL
                        AND `saving_action` IS NULL
                    )
                    OR
                    (
                        `type` = 'saving'
                        AND `category_id` IS NULL
                        AND `savings_goal_id` IS NOT NULL
                        AND `saving_action` IS NOT NULL
                        AND `saving_action` IN ('deposit', 'withdrawal')
                    )
                )
                SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_update');

            $this->createSqliteTriggers(false);
        } else {
            throw new RuntimeException(
                'Unsupported database driver: '.$driver
            );
        }
    }

    private function createSqliteTriggers(bool $allowUncategorized): void
    {
        $categoryRule = $allowUncategorized
            ? ''
            : 'AND NEW.category_id IS NOT NULL';

        $integrityRule = "
            (
                NEW.type IN ('income', 'expense')
                {$categoryRule}
                AND NEW.savings_goal_id IS NULL
                AND NEW.saving_action IS NULL
            )
            OR
            (
                NEW.type = 'saving'
                AND NEW.category_id IS NULL
                AND NEW.savings_goal_id IS NOT NULL
                AND NEW.saving_action IS NOT NULL
                AND NEW.saving_action IN ('deposit', 'withdrawal')
            )
        ";

        foreach (['insert' => 'INSERT', 'update' => 'UPDATE OF type, category_id, savings_goal_id, saving_action, amount'] as $suffix => $event) {
            DB::unprepared("
                CREATE TRIGGER transactions_integrity_{$suffix}
                BEFORE {$event} ON transactions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'invalid transaction type combination')
                    WHERE NOT ({$integrityRule});

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
            ");
        }
    }
};
