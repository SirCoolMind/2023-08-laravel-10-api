<?php

namespace HafizRuslan\Finance\app\Console\Commands;

use Carbon\Carbon;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Support\AccountBalance;
use Illuminate\Console\Command;

class DispatchDailyBalanceJob extends Command
{
    protected $signature = 'finance-balance:daily {date? : The date for balance calculation (Y-m-d)}';

    protected $description = 'Dispatch daily account balance calculation for all accounts';

    public function handle()
    {
        $date = $this->argument('date') ?? Carbon::now()->toDateString();

        // Validate format (optional but recommended)
        if (!Carbon::hasFormat($date, 'Y-m-d')) {
            $this->error('Invalid date format. Please use Y-m-d (e.g., 2025-08-26).');

            return Command::FAILURE;
        }

        $this->info("START Dispatch balance job for all accounts on {$date}.");

        MoneyAccount::query()->select('id')->chunkById(500, function ($accounts) use ($date) {
            AccountBalance::recalculate($accounts->modelKeys(), $date);
        });

        $this->info("END Dispatched balance job for all accounts on {$date}.");

        return Command::SUCCESS;
    }
}
