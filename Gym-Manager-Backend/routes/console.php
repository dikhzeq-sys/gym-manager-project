<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('gym:send-expiry-reminders')->everyMinute()->withoutOverlapping();
