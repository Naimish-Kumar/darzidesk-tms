<?php

namespace App\Console\Commands;

use App\Services\OrderReminderService;
use Illuminate\Console\Command;

/**
 * Hourly: trial/fitting and delivery reminders to customers, overdue alerts to shop owners.
 * Safe to run any number of times: every send is recorded in order_reminders and never repeated.
 */
class SendOrderReminders extends Command
{
    protected $signature = 'reminders:send {--shop= : Only this shop (owner user id)}';

    protected $description = 'Send trial, delivery and overdue order reminders';

    public function handle(OrderReminderService $service): int
    {
        $counts = $service->run($this->option('shop') ? (int) $this->option('shop') : null);

        $this->info(sprintf(
            'Shops: %d, trial: %d, delivery: %d, overdue alerts: %d, failed: %d',
            $counts['shops'], $counts['trial'], $counts['delivery'], $counts['overdue'], $counts['failed']
        ));

        return self::SUCCESS;
    }
}
