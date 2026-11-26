<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `savings_goals` ADD CONSTRAINT `savings_goals_target_amount_positive_check` CHECK (`target_amount` > 0)');
        } elseif ($driver === 'sqlite') {
            // SQLite cannot ALTER TABLE ADD CONSTRAINT; triggers mirror the MySQL CHECK.
            $events = [
                'insert' => 'INSERT',
                'update' => 'UPDATE OF target_amount',
            ];

            foreach ($events as $suffix => $event) {
                DB::unprepared("
                    CREATE TRIGGER savings_goals_target_amount_positive_{$suffix}
                    BEFORE {$event} ON savings_goals
                    FOR EACH ROW
                    BEGIN
                        SELECT RAISE(ABORT, 'savings goal target_amount must be greater than zero')
                        WHERE NEW.target_amount <= 0;
                    END;
                ");
            }
        } else {
            throw new RuntimeException('Unsupported database driver: '.$driver);
        }
    }

    public function down(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE `savings_goals` DROP CHECK `savings_goals_target_amount_positive_check`');
        } elseif ($driver === 'sqlite') {
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_amount_positive_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS savings_goals_target_amount_positive_update');
        } else {
            throw new RuntimeException('Unsupported database driver: '.$driver);
        }
    }
};
