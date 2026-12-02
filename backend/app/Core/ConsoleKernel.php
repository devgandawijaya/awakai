<?php

namespace App\Core;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as BaseConsoleKernel;

class ConsoleKernel extends BaseConsoleKernel
{
    /**
     * The Artisan commands provided by the application.
     *
     * @var array
     */
    protected $commands = [
        \App\Modules\Social\Commands\RefreshSocialTokensCommand::class,
        \App\Modules\Publishing\Commands\DispatchScheduledPostsCommand::class,
        \App\Modules\Analytics\Commands\SyncPlatformMetricsCommand::class,
        \App\Modules\Automation\Commands\DispatchAutomationsCommand::class,
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Horizon metric snapshot
        $schedule->command('horizon:snapshot')->everyFiveMinutes();

        // Expired token check
        $schedule->command('social:refresh-tokens')->hourly();

        // Scan and dispatch scheduled posts every minute
        $schedule->command('publishing:dispatch-scheduled')->everyMinute();

        // Sync social media platform metrics every 6 hours
        $schedule->command('analytics:sync-metrics')->everySixHours()->withoutOverlapping();

        // Dispatch due autonomous AI automations every minute
        $schedule->command('automations:dispatch')->everyMinute()->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        if (is_dir(__DIR__.'/Commands')) {
            $this->load(__DIR__.'/Commands');
        }

        if (file_exists(base_path('routes/console.php'))) {
            require base_path('routes/console.php');
        }
    }
}
