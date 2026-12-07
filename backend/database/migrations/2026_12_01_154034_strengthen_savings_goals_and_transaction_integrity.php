<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        // Jangan menerapkan constraint jika ada data lama yang tidak valid.
        $invalidGoals = DB::table('savings_goals')
            ->where('target_amount', '<=', 0)
            ->count();

        if ($invalidGoals > 0) {
            throw new RuntimeException(
                "Migration dibatalkan: ditemukan {$invalidGoals} savings goal dengan target_amount <= 0."
            );
        }

        if ($driver === 'mysql') {

            // Ganti aturan kombinasi transaksi.
            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                DROP CHECK `transactions_type_combination_check`
            SQL);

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
                        AND `saving_action` IN ('deposit', 'withdrawal')
                    )
                )
            SQL);

        } elseif ($driver === 'sqlite') {
            // Constraint target tabungan melalui trigger.
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_update');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER savings_goals_target_insert
                BEFORE INSERT ON savings_goals
                FOR EACH ROW
                WHEN NEW.target_amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'savings goal target must be greater than zero');
                END;
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER savings_goals_target_update
                BEFORE UPDATE OF target_amount ON savings_goals
                FOR EACH ROW
                WHEN NEW.target_amount <= 0
                BEGIN
                    SELECT RAISE(ABORT, 'savings goal target must be greater than zero');
                END;
            SQL);

            // Ganti trigger integritas transaksi.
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
                                AND NEW.saving_action IN ('deposit', 'withdrawal')
                            )
                        );

                        SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                        WHERE NEW.amount <= 0;
                    END;
                ");
            }

        } else {
            throw new RuntimeException(
                'Unsupported database driver: '.$driver
            );
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        // Jangan mengembalikan aturan lama jika sudah ada
        // pengeluaran tanpa kategori yang tersimpan.
        $uncategorizedExpenses = DB::table('transactions')
            ->where('type', 'expense')
            ->whereNull('category_id')
            ->count();

        if ($uncategorizedExpenses > 0) {
            throw new RuntimeException(
                'Rollback dibatalkan: terdapat pengeluaran tanpa kategori. '
                .'Constraint lama tidak dapat diterapkan kembali.'
            );
        }

        if ($driver === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE `transactions`
                DROP CHECK `transactions_type_combination_check`
            SQL);

            // Kembalikan aturan transaksi lama.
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
                    OR (
                        `type` = 'saving'
                        AND `category_id` IS NULL
                        AND `savings_goal_id` IS NOT NULL
                        AND `saving_action` IN ('deposit', 'withdrawal')
                    )
                )
            SQL);

        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_update');

            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS transactions_integrity_update');

            // Kembalikan trigger transaksi lama.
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
                                NEW.type IN ('income', 'expense')
                                AND NEW.category_id IS NOT NULL
                                AND NEW.savings_goal_id IS NULL
                                AND NEW.saving_action IS NULL
                            )
                            OR (
                                NEW.type = 'saving'
                                AND NEW.category_id IS NULL
                                AND NEW.savings_goal_id IS NOT NULL
                                AND NEW.saving_action IN ('deposit', 'withdrawal')
                            )
                        );

                        SELECT RAISE(ABORT, 'transaction amount must be greater than zero')
                        WHERE NEW.amount <= 0;
                    END;
                ");
            }

        } else {
            throw new RuntimeException(
                'Unsupported database driver: '.$driver
            );
        }
    }
};
