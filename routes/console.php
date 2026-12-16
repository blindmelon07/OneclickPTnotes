<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:clean')->daily()->at('01:00');
Schedule::command('backup:run')->daily()->at('01:30');
Schedule::command('backup:monitor')->daily()->at('02:00');

Schedule::command('visits:send-reminders')->hourly()->withoutOverlapping();

Schedule::command('athletes:send-payment-reminders')
    ->dailyAt(config('athletes.reminders.send_at'))
    ->timezone(config('athletes.timezone'))
    ->withoutOverlapping();
