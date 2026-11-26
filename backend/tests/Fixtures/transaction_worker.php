<?php

use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $userId, $goalId, $amount, $action, $startAt] = $argv;

// Wait for the shared barrier so both workers hit the service at the same time.
$delay = (float) $startAt - microtime(true);
if ($delay > 0) {
    usleep((int) ($delay * 1_000_000));
}

try {
    app(TransactionService::class)->create(User::findOrFail((int) $userId), [
        'type' => 'saving',
        'savings_goal_id' => (int) $goalId,
        'saving_action' => $action,
        'amount' => (int) $amount,
        'transaction_date' => date('Y-m-d'),
        'description' => 'Concurrent '.$action,
    ]);

    fwrite(STDOUT, "created\n");
    exit(0);
} catch (ValidationException $exception) {
    fwrite(STDOUT, 'rejected: '.$exception->getMessage()."\n");
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
