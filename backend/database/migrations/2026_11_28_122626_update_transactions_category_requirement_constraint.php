
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                DROP CHECK `transactions_type_combination_check`,
                ADD CONSTRAINT `transactions_type_combination_check` CHECK (
                    (
                        `type` = 'income'
                        AND `category_id` IS NOT NULL
                        AND `savings_goal_id` IS NULL
                        AND `saving_action` IS NULL
                    )
                    OR
                    (
                        `type` = 'expense'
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

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS transactions_integrity_insert'
            );

            DB::unprepared(
                'DROP TRIGGER IF EXISTS transactions_integrity_update'
            );

            // Trigger INSERT.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER transactions_integrity_insert
                BEFORE INSERT ON transactions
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
                        OR
                        (
                            NEW.type = 'expense'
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
                    );

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
                SQL);

            // Trigger UPDATE.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER transactions_integrity_update
                BEFORE UPDATE OF
                    type,
                    category_id,
                    savings_goal_id,
                    saving_action,
                    amount
                ON transactions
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
                        OR
                        (
                            NEW.type = 'expense'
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
                    );

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
                SQL);

            return;
        }

        throw new RuntimeException(
            'Unsupported database driver: '.$driver
        );
    }

    public function down(): void
    {
        // Jangan rollback jika terdapat expense tanpa kategori.
        // Data transaksi tidak boleh dihapus hanya demi rollback schema.
        $hasUncategorizedExpense = DB::table('transactions')
            ->where('type', 'expense')
            ->whereNull('category_id')
            ->exists();

        if ($hasUncategorizedExpense) {
            throw new RuntimeException(
                'Rollback dibatalkan: masih terdapat transaksi expense tanpa kategori. '
                .'Tangani transaksi tersebut terlebih dahulu sebelum memulihkan constraint lama.'
            );
        }

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                DROP CHECK `transactions_type_combination_check`,
                ADD CONSTRAINT `transactions_type_combination_check` CHECK (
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

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(
                'DROP TRIGGER IF EXISTS transactions_integrity_insert'
            );

            DB::unprepared(
                'DROP TRIGGER IF EXISTS transactions_integrity_update'
            );

            // Pulihkan trigger INSERT dengan aturan lama.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER transactions_integrity_insert
                BEFORE INSERT ON transactions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'invalid transaction type combination')
                    WHERE NOT (
                        (
                            NEW.type IN ('income', 'expense')
                            AND NEW.category_id IS NOT NULL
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
                    );

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
                SQL);

            // Pulihkan trigger UPDATE dengan aturan lama.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER transactions_integrity_update
                BEFORE UPDATE OF
                    type,
                    category_id,
                    savings_goal_id,
                    saving_action,
                    amount
                ON transactions
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'invalid transaction type combination')
                    WHERE NOT (
                        (
                            NEW.type IN ('income', 'expense')
                            AND NEW.category_id IS NOT NULL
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
                    );

                    SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                    WHERE NEW.amount <= 0;
                END;
                SQL);

            return;
        }

        throw new RuntimeException(
            'Unsupported database driver: '.$driver
        );
    }
};
