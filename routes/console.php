<?php

use App\EmailOperations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(EmailOperations::class)->schedulerHeartbeat())->name('email-operations-heartbeat')->everyMinute();
Schedule::command('marketing:dispatch-automations')->everyFiveMinutes()->withoutOverlapping();

Schedule::command('content:publish-due')->everyMinute()->withoutOverlapping();
Schedule::command('campaigns:dispatch-due')->everyMinute()->withoutOverlapping();

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('studio-audio:reconcile')->everyMinute()->withoutOverlapping();

Schedule::command('live-inputs:reconcile')->everyMinute()->withoutOverlapping();

Schedule::command('word-slides:cleanup')->hourly()->withoutOverlapping();
