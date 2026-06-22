<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Расписание задаётся в bootstrap/app.php (withSchedule).
     */
    protected function schedule(Schedule $schedule): void
    {
        //
    }
}
