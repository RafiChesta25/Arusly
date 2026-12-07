<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('mysql')]
class BudgetConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (($_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION')) !== 'mysql') {
            return;
        }

        $database = $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'arusly_test';

        $pdo = new \PDO(
            sprintf(
                'mysql:host=%s;port=%s',
                $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1',
                $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '3306',
            ),
            $_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root',
            $_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '',
        );

        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped(
                'Budget concurrency tests require MySQL.'
            );
        }
    }

    public function test_concurrent_overall_budgets_cannot_overlap(): void
    {
        $user = User::create([
            'name' => 'Budget Race User',
            'email' => 'budget-race@example.com',
            'password' => 'x',
        ]);

        $results = $this->race([
            [
                $user->id,
                '2026-11-01',
                '2026-11-30',
            ],
            [
                $user->id,
                '2026-11-15',
                '2026-12-15',
            ],
        ]);

        $this->assertSame(
            1,
            $this->exitCount($results, 0),
            'Exactly one budget should succeed: '.json_encode($results)
        );

        $this->assertSame(
            1,
            $this->exitCount($results, 2),
            'The overlapping budget should be rejected: '.json_encode($results)
        );

        $this->assertSame(
            0,
            $this->exitCount($results, 1),
            'No worker may crash: '.json_encode($results)
        );

        $budgets = $user->budgets()->get();

        $this->assertCount(1, $budgets);

        $budget = $budgets->first();

        $this->assertSame('overall', $budget->scope);
        $this->assertSame(100000, (int) $budget->amount_limit);

        $this->assertTrue(
            (
                $budget->period_start->toDateString() === '2026-11-01'
                && $budget->period_end->toDateString() === '2026-11-30'
            )
            || (
                $budget->period_start->toDateString() === '2026-11-15'
                && $budget->period_end->toDateString() === '2026-12-15'
            ),
            'The saved budget must match one of the competing requests.'
        );
    }

    /**
     * @param  array<int, array{0: int, 1: string, 2: string}>  $jobs
     * @return array<int, array{exit: int|null, output: string}>
     */
    private function race(array $jobs): array
    {
        $start = (string) (microtime(true) + 2.5);

        $env = [
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => (string) config('database.connections.mysql.host'),
            'DB_PORT' => (string) config('database.connections.mysql.port'),
            'DB_DATABASE' => (string) config('database.connections.mysql.database'),
            'DB_USERNAME' => (string) config('database.connections.mysql.username'),
            'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
            'APP_ENV' => 'testing',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];

        $processes = array_map(
            fn (array $job) => Process::env($env)->start([
                PHP_BINARY,
                base_path('tests/Fixtures/budget_worker.php'),
                (string) $job[0],
                $job[1],
                $job[2],
                $start,
            ]),
            $jobs
        );

        return array_map(function ($process) {
            $result = $process->wait();

            return [
                'exit' => $result->exitCode(),
                'output' => trim(
                    $result->output().$result->errorOutput()
                ),
            ];
        }, $processes);
    }

    /**
     * Menghitung jumlah worker berdasarkan exit code.
     */
    private function exitCount(array $results, int $exitCode): int
    {
        return count(array_filter(
            $results,
            fn (array $result) => $result['exit'] === $exitCode
        ));
    }
}
