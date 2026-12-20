<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('inventory:reorder')->everyMinute()->withoutOverlapping();
        $schedule->command('integration:materialize-mixtures --limit=50')
            ->everyMinute()
            ->withoutOverlapping();
        $schedule->command('integration:retry-webhooks --limit=50')
            ->everyMinute()
            ->withoutOverlapping();

        $schedule->command('agents:run-due')->everyMinute()->withoutOverlapping(10);
        $schedule->command('inventory:expire-remainders')
            ->everyFiveMinutes()
            ->withoutOverlapping();
        $schedule->command('suppliers:import-farmasoma')
            ->everyFifteenMinutes()
            ->when(fn () => (int) config('services.purchase_orders.supplier_buyer_id') > 0)
            ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
