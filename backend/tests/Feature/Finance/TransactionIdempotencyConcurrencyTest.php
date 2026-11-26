<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('mysql')]
class TransactionIdempotencyConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if (($_ENV['DB_CONNECTION'] ?? getenv('DB_CONNECTION')) !== 'mysql') {
            return;
        }

        $database = $_ENV['DB_DATABASE'] ?? getenv('DB_DATABASE') ?: 'arusly_test';

        // Never allow this destructive migration-based test to touch a non-test database.
        if (! str_ends_with($database, '_test')) {
            throw new \RuntimeException(
                'Refusing to run idempotency concurrency tests: configure a dedicated MySQL database whose name ends with _test.'
            );
        }

        $host = $_ENV['DB_HOST'] ?? getenv('DB_HOST') ?: '127.0.0.1';
        $port = $_ENV['DB_PORT'] ?? getenv('DB_PORT') ?: '3306';
        $username = $_ENV['DB_USERNAME'] ?? getenv('DB_USERNAME') ?: 'root';
        $password = $_ENV['DB_PASSWORD'] ?? getenv('DB_PASSWORD') ?: '';

        $pdo = new \PDO("mysql:host={$host};port={$port}", $username, $password);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.$database.'`');
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Idempotency concurrency tests require the MySQL test connection.');
        }
    }

    public function test_concurrent_requests_with_the_same_key_create_only_one_transaction(): void
    {
        $user = User::create([
            'name' => 'Concurrent User',
            'email' => 'idempotency-concurrency@example.com',
            'password' => 'StrongPassword2026!',
        ]);

        $category = $user->categories()->create([
            'name' => 'Salary',
            'type' => 'income',
            'is_active' => true,
        ]);

        $key = 'concurrent-idempotency-key-0001';
        $results = $this->race($user->id, $category->id, $key);

        $this->assertCount(2, $results);
        $this->assertSame(0, $results[0]['exit'], $results[0]['output']);
        $this->assertSame(0, $results[1]['exit'], $results[1]['output']);

        $first = json_decode($results[0]['output'], true, 512, JSON_THROW_ON_ERROR);
        $second = json_decode($results[1]['output'], true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame($first['transaction_id'], $second['transaction_id']);
        $this->assertNotSame($first['replayed'], $second['replayed']);
        $this->assertSame(1, $user->transactions()->count());
        $this->assertDatabaseCount('idempotency_keys', 1);
    }

    /**
     * @return array<int, array{exit: int|null, output: string}>
     */
    private function race(int $userId, int $categoryId, string $key): array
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

        $processes = [1, 2];
        $processes = array_map(fn () => Process::env($env)->start([
            PHP_BINARY,
            base_path('tests/Fixtures/idempotency_worker.php'),
            (string) $userId,
            (string) $categoryId,
            $key,
            $start,
        ]), $processes);

        return array_map(function ($process) {
            $result = $process->wait();

            return [
                'exit' => $result->exitCode(),
                'output' => trim($result->output().$result->errorOutput()),
            ];
        }, $processes);
    }
}
