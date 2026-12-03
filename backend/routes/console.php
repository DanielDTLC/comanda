<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();
Schedule::command('invoices:sync')->everyMinute()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
