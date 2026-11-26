<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('savings_goal_id')->nullable();
            $table->enum('type', ['income', 'expense', 'saving']);
            $table->enum('saving_action', ['deposit', 'withdrawal'])->nullable();
            $table->unsignedBigInteger('amount');
            $table->date('transaction_date');
            $table->string('description', 150);
            $table->text('notes')->nullable();
            $table->timestamps();

            // Composite FKs keep a row from pointing at another user's category/goal.
            $table->foreign(['category_id', 'user_id'])
                ->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
            $table->foreign(['savings_goal_id', 'user_id'])
                ->references(['id', 'user_id'])->on('savings_goals')->restrictOnDelete();

            $table->index(['user_id', 'transaction_date']);
            $table->index(['user_id', 'type', 'transaction_date']);
            $table->index(['user_id', 'category_id', 'transaction_date']);
            $table->index(['user_id', 'savings_goal_id', 'transaction_date']);
        });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE `transactions` ADD CONSTRAINT `transactions_type_combination_check` CHECK (
                    (`type` IN ('income', 'expense') AND `category_id` IS NOT NULL
                        AND `savings_goal_id` IS NULL AND `saving_action` IS NULL)
                    OR (`type` = 'saving' AND `category_id` IS NULL AND `savings_goal_id` IS NOT NULL
                        AND `saving_action` IS NOT NULL AND `saving_action` IN ('deposit', 'withdrawal'))
                )
                SQL);

            DB::statement('ALTER TABLE `transactions` ADD CONSTRAINT `transactions_amount_positive_check` CHECK (`amount` > 0)');
        } elseif ($driver === 'sqlite') {
            // SQLite cannot ALTER TABLE ADD CONSTRAINT; triggers mirror the MySQL CHECKs.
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
                            (NEW.type IN ('income', 'expense') AND NEW.category_id IS NOT NULL
                                AND NEW.savings_goal_id IS NULL AND NEW.saving_action IS NULL)
                            OR (NEW.type = 'saving' AND NEW.category_id IS NULL
                                AND NEW.savings_goal_id IS NOT NULL
                                AND NEW.saving_action IS NOT NULL
                                AND NEW.saving_action IN ('deposit', 'withdrawal'))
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

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
