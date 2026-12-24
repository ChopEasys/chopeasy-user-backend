<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('notifications:clear-read')->daily();
Schedule::command('update:trending-products')->weekly();
Schedule::command('model:prune')->daily();
Schedule::command('orders:process-recurring')->everyMinute()->withoutOverlapping();
Schedule::command('push:deduction-reminders')->everyMinute();
Schedule::command('push:weekly-deduction-reminders')->weeklyOn(1, '08:00')->timezone('Africa/Lagos')->withoutOverlapping();
Schedule::command('ambassador:evaluate-rewards')->daily();
