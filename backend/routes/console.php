<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tâches planifiées. En production : une entrée cron
| "* * * * * php /chemin/artisan schedule:run" ou Vercel Cron.
*/

Schedule::command('codyng:notify-due-reminders')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('codyng:sync-inbox')->everyFiveMinutes()->withoutOverlapping();
