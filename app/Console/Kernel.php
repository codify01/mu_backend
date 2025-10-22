<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('withdraw:weekly')->weeklyOn(5,'00:00');
        $schedule->command('bonus:binary-pairing')->everyMinute();
        $schedule->command('bonus:rank-achievement')->everyMinute();
    }
    // protected function schedules(Schedule $schedule)
    // {
    //     $schedule->command('pv:check-incentives')->everyMinute();// Run every hour
        
    // }

    /**
     * Register the commands for the application.
     */
    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}