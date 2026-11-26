<?php

namespace Tests\Feature\Finance;

use App\Models\SavingsGoal;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('mysql')]
class TransactionConcurrencyTest extends TestCase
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
            $this->markTestSkipped('Concurrency tests require the MySQL test connection.');
        }
    }

    public function test_concurrent_deposits_cannot_overspend_available_balance(): void
    {
        [$user, $goal] = $this->seedBalance(100000);

        $results = $this->race([
            [$user->id, $goal->id, 60000, 'deposit'],
            [$user->id, $goal->id, 60000, 'deposit'],
        ]);

        $this->assertSame(1, $this->exitCount($results, 0), 'Exactly one deposit should succeed: '.json_encode($results));
        $this->assertSame(1, $this->exitCount($results, 2), 'The other deposit should be rejected: '.json_encode($results));
        $this->assertSame(0, $this->exitCount($results, 1), 'No worker may crash: '.json_encode($results));

        $balances = $this->service()->balances($user);
        $this->assertSame(60000, $balances['total_savings']);
        $this->assertSame(40000, $balances['available_balance']);
        $this->assertGreaterThanOrEqual(0, $balances['available_balance']);
        $this->assertSame(1, $user->transactions()->where('type', 'saving')->count());
    }

    public function test_concurrent_withdrawals_cannot_overspend_a_goal(): void
    {
        [$user, $goal] = $this->seedBalance(100000);

        $this->service()->create($user, $this->savingPayload($goal, 'deposit', 100000));

        $results = $this->race([
            [$user->id, $goal->id, 60000, 'withdrawal'],
            [$user->id, $goal->id, 60000, 'withdrawal'],
        ]);

        $this->assertSame(1, $this->exitCount($results, 0), 'Exactly one withdrawal should succeed: '.json_encode($results));
        $this->assertSame(1, $this->exitCount($results, 2), 'The other withdrawal should be rejected: '.json_encode($results));
        $this->assertSame(0, $this->exitCount($results, 1), 'No worker may crash: '.json_encode($results));

        $goalBalance = $this->service()->goalBalance($user, $goal->id);
        $this->assertSame(40000, $goalBalance);
        $this->assertGreaterThanOrEqual(0, $goalBalance);
        $this->assertSame(1, $user->transactions()->where('saving_action', 'withdrawal')->count());
    }

    /**
     * @return array{0: User, 1: SavingsGoal}
     */
    private function seedBalance(int $amount): array
    {
        $user = User::create(['name' => 'User', 'email' => 'race@example.com', 'password' => 'x']);
        $category = $user->categories()->create(['name' => 'Salary', 'type' => 'income']);
        $goal = $user->savingsGoals()->create(['name' => 'Emergency', 'target_amount' => 500000]);

        $this->service()->create($user, [
            'type' => 'income',
            'category_id' => $category->id,
            'amount' => $amount,
            'transaction_date' => '2026-11-20',
            'description' => 'Salary',
        ]);

        return [$user, $goal];
    }

    private function savingPayload(SavingsGoal $goal, string $action, int $amount): array
    {
        return [
            'type' => 'saving',
            'savings_goal_id' => $goal->id,
            'saving_action' => $action,
            'amount' => $amount,
            'transaction_date' => '2026-11-20',
            'description' => 'Savings',
        ];
    }

    /**
     * @param  array<int, array{0: int, 1: int, 2: int, 3: string}>  $jobs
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

        $processes = array_map(fn (array $job) => Process::env($env)->start([
            PHP_BINARY,
            base_path('tests/Fixtures/transaction_worker.php'),
            (string) $job[0],
            (string) $job[1],
            (string) $job[2],
            $job[3],
            $start,
        ]), $jobs);

        return array_map(function ($process) {
            $result = $process->wait();

            return [
                'exit' => $result->exitCode(),
                'output' => trim($result->output().$result->errorOutput()),
            ];
        }, $processes);
    }

    private function exitCount(array $results, int $exitCode): int
    {
        return count(array_filter($results, fn (array $result) => $result['exit'] === $exitCode));
    }

    private function service(): TransactionService
    {
        return app(TransactionService::class);
    }
}
