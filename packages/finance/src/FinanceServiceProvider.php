<?php

namespace HafizRuslan\Finance;

use HafizRuslan\Finance\Console\Commands\DispatchDailyBalanceJob;
use HafizRuslan\Finance\Models\MoneyTransaction;
use HafizRuslan\Finance\Models\MoneyTransfer;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class FinanceServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Relation::morphMap([
            'HafizRuslan\\Finance\\app\\Models\\MoneyTransaction' => MoneyTransaction::class,
            'HafizRuslan\\Finance\\app\\Models\\MoneyTransfer'    => MoneyTransfer::class,
        ]);

        $this->loadRoutesFrom(__DIR__.'/routes/api.php');
        $this->loadMigrationsFrom(__DIR__.'/database/migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([
                DispatchDailyBalanceJob::class,
            ]);

            // Carry every account's balance into the new day.
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command(DispatchDailyBalanceJob::class)
                    ->dailyAt('01:00')
                    ->withoutOverlapping()
                    ->onFailure(fn () => Log::error('Scheduled finance-balance:daily failed'));
            });
        }
    }
}
