<?php

namespace App\Core;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as BaseConsoleKernel;

class ConsoleKernel extends BaseConsoleKernel
{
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
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
        $this->commands([
            \App\Modules\Social\Commands\RefreshSocialTokensCommand::class,
            \App\Modules\Publishing\Commands\DispatchScheduledPostsCommand::class,
        ]);

        require base_path('routes/console.php');
    }
}
