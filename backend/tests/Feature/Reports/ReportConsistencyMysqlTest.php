<?php

namespace Tests\Feature\Reports;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

/**
 * Menjalankan audit konsistensi yang sama terhadap MySQL test database.
 */
#[Group('mysql')]
class ReportConsistencyMysqlTest extends ReportConsistencyTest
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('mysql', DB::connection()->getDriverName());
    }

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
}
