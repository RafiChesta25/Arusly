<?php

use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $userId, $categoryId, $idempotencyKey, $startAt] = $argv;

$delay = (float) $startAt - microtime(true);
if ($delay > 0) {
    usleep((int) ($delay * 1_000_000));
}

try {
    $result = app(TransactionService::class)->createIdempotent(
        User::findOrFail((int) $userId),
        [
            'type' => 'income',
            'category_id' => (int) $categoryId,
            'amount' => 100000,
            'transaction_date' => date('Y-m-d'),
            'description' => 'Concurrent idempotent income',
        ],
        $idempotencyKey
    );

    fwrite(STDOUT, json_encode([
        'transaction_id' => $result['body']['data']['id'],
        'replayed' => $result['replayed'],
    ], JSON_THROW_ON_ERROR));
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
