<?php

use App\Models\User;
use App\Services\BudgetService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if ($argc !== 5) {
    fwrite(STDERR, "Invalid worker arguments.\n");
    exit(1);
}

[, $userId, $periodStart, $periodEnd, $startAt] = $argv;

// Wait for the shared barrier so both workers start together.
$delay = (float) $startAt - microtime(true);

if ($delay > 0) {
    usleep((int) ($delay * 1_000_000));
}

try {
    app(BudgetService::class)->create(
        User::findOrFail((int) $userId),
        [
            'scope' => 'overall',
            'name' => 'Concurrent overall budget',
            'amount_limit' => 100000,
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
        ]
    );

    fwrite(STDOUT, "created\n");
    exit(0);
} catch (ValidationException $exception) {
    fwrite(STDOUT, 'rejected: '.$exception->getMessage()."\n");
    exit(2);
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        get_class($exception).': '.$exception->getMessage()."\n"
    );

    exit(1);
}
