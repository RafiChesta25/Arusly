<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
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
                    `type` = 'income'
                    AND `category_id` IS NOT NULL
                    AND `savings_goal_id` IS NULL
                    AND `saving_action` IS NULL
                )
                OR (
                    `type` = 'expense'
                    AND `savings_goal_id` IS NULL
                    AND `saving_action` IS NULL
                )
                OR (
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

            $events = [
                'insert' => 'INSERT',
                'update' => 'UPDATE OF type, category_id, savings_goal_id, saving_action, amount',
            ];

            foreach ($events as $suffix => $event) {
                DB::unprepared("
                CREATE TRIGGER transactions_integrity_{$suffix}
                BEFORE {$event} ON transactions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'invalid transaction type combination')
                    WHERE NOT (
                        (
                            NEW.type = 'income'
                            AND NEW.category_id IS NOT NULL
                            AND NEW.savings_goal_id IS NULL
                            AND NEW.saving_action IS NULL
                        )
                        OR (
                            NEW.type = 'expense'
                            AND NEW.savings_goal_id IS NULL
                            AND NEW.saving_action IS NULL
                        )
                        OR (
                            NEW.type = 'saving'
                            AND NEW.category_id IS NULL
                            AND NEW.savings_goal_id IS NOT NULL
                            AND NEW.saving_action IS NOT NULL
                            AND NEW.saving_action IN ('deposit', 'withdrawal')
                        )
                    );

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
            ");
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
        //
    }
};
