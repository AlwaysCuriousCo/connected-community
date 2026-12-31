<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('news:send-emails')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('community:announce-scheduled')->everyMinute()->withoutOverlapping()->onOneServer();

Schedule::command('events:fill-seats')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

// Hourly, so each reminder goes out about a day before its own event starts.
Schedule::command('events:send-reminders')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('questions:follow-up')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('members:nudge')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('digest:send')->hourly()->withoutOverlapping()->onOneServer();

Schedule::command('events:invite-recaps')->hourly()->withoutOverlapping()->onOneServer();
