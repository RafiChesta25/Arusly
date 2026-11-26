<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->enum('scope', ['overall', 'category']);
            $table->string('name', 100);
            $table->unsignedBigInteger('amount_limit');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamps();

            $table->foreign(['category_id', 'user_id'])
                ->references(['id', 'user_id'])->on('categories')->restrictOnDelete();

            $table->index(['user_id', 'scope', 'category_id', 'period_start', 'period_end']);
        });

        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(<<<'SQL'
                ALTER TABLE `budgets` ADD CONSTRAINT `budgets_scope_category_check` CHECK (
                    (`scope` = 'overall' AND `category_id` IS NULL)
                    OR (`scope` = 'category' AND `category_id` IS NOT NULL)
                )
                SQL);

            DB::statement('ALTER TABLE `budgets` ADD CONSTRAINT `budgets_amount_limit_positive_check` CHECK (`amount_limit` > 0)');
            DB::statement('ALTER TABLE `budgets` ADD CONSTRAINT `budgets_period_range_check` CHECK (`period_end` >= `period_start`)');
        } elseif ($driver === 'sqlite') {
            // SQLite cannot ALTER TABLE ADD CONSTRAINT; triggers mirror the MySQL CHECKs.
            $events = [
                'insert' => 'INSERT',
                'update' => 'UPDATE OF scope, category_id, amount_limit, period_start, period_end',
            ];

            foreach ($events as $suffix => $event) {
                DB::unprepared("
                    CREATE TRIGGER budgets_integrity_{$suffix}
                    BEFORE {$event} ON budgets
                    FOR EACH ROW
                    BEGIN
                        SELECT RAISE(ABORT, 'budget scope and category_id do not match')
                        WHERE NOT (
                            (NEW.scope = 'overall' AND NEW.category_id IS NULL)
                            OR (NEW.scope = 'category' AND NEW.category_id IS NOT NULL)
                        );

                        SELECT RAISE(ABORT, 'budget amount_limit must be greater than zero')
                        WHERE NEW.amount_limit <= 0;

                        SELECT RAISE(ABORT, 'budget period_end must not be before period_start')
                        WHERE NEW.period_end < NEW.period_start;
                    END;
                ");
            }
        } else {
            throw new RuntimeException('Unsupported database driver: '.$driver);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
