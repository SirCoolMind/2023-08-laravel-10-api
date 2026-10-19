<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Schedule
|--------------------------------------------------------------------------
|
| Run `php artisan schedule:run` every minute (cron) or `schedule:work`.
| Packages add their own entries, e.g. finance-balance:daily in the
| FinanceServiceProvider.
|
*/

Schedule::command('backup:run --only-db')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error('Scheduled backup:run failed'))
    ->onSuccess(fn () => Log::info('Scheduled backup:run finished'));

Schedule::command('backup:clean')
    ->dailyAt('01:30')
    ->withoutOverlapping()
    ->onFailure(fn () => Log::error('Scheduled backup:clean failed'))
    ->onSuccess(fn () => Log::info('Scheduled backup:clean finished'));
