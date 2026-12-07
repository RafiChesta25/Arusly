<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Console\Command;

class SyncSavingsNotifications extends Command
{
    protected $signature = 'notifications:sync-savings';

    protected $description = 'Create savings goal deadline and overdue notifications';

    public function handle(NotificationService $notifications): int
    {
        $created = 0;

        User::query()
            ->whereHas('savingsGoals', function ($query) {
                $query->where('status', 'active')
                    ->whereNotNull('deadline');
            })
            ->chunkById(100, function ($users) use ($notifications, &$created) {
                foreach ($users as $user) {
                    $created += $notifications->syncSavingsDeadlines($user);
                }
            });

        $this->info("Created {$created} savings notification(s).");

        return self::SUCCESS;
    }
}
