<?php

namespace HafizRuslan\Finance\app\Jobs;

use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyBalance;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Rebuild the daily closing balance of an account (or every account) from a given date until today.
 */
class ProcessAccountBalance implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    protected ?int $accountId;

    protected Carbon $startDate;

    public function __construct(?int $accountId = null, ?string $startDate = null)
    {
        $this->accountId = $accountId;
        $this->startDate = Carbon::parse($startDate ?? now()->toDateString())->startOfDay();
    }

    public function handle(): void
    {
        Log::info('Finance ProcessAccountBalance', [
            'account_id' => $this->accountId,
            'start_date' => $this->startDate->toDateString(),
        ]);

        if ($this->accountId) {
            $account = MoneyAccount::find($this->accountId);

            // The account may have been deleted between dispatch and handling.
            if ($account) {
                $this->setBalance($account);
            }

            return;
        }

        MoneyAccount::query()->each(fn (MoneyAccount $account) => $this->setBalance($account));
    }

    private function setBalance(MoneyAccount $account): void
    {
        $signedAmount = DB::raw("CASE WHEN type = '".FinanceTypeEnum::INCOME->value."' THEN amount ELSE -amount END");

        // Opening balance: everything before the start date, summed in the database.
        $runningBalance = (int) MoneyTransaction::query()
            ->where('money_account_id', $account->id)
            ->where('transaction_date', '<', $this->startDate)
            ->sum($signedAmount);

        // Net movement per day from the start date onward.
        $dailyMovement = MoneyTransaction::query()
            ->where('money_account_id', $account->id)
            ->where('transaction_date', '>=', $this->startDate)
            ->get(['transaction_date', 'type', 'amount'])
            ->groupBy(fn (MoneyTransaction $txn) => Carbon::parse($txn->getRawOriginal('transaction_date'))->toDateString())
            ->map(fn ($txns) => $txns->sum(fn (MoneyTransaction $txn) => $txn->type === FinanceTypeEnum::INCOME ? $txn->amount : -$txn->amount));

        $rows = [];
        $now = now()->toDateTimeString();
        $end = now()->endOfDay();

        for ($current = $this->startDate->copy(); $current <= $end; $current->addDay()) {
            $runningBalance += $dailyMovement[$current->toDateString()] ?? 0;

            $rows[] = [
                'money_account_id' => $account->id,
                'transaction_date' => $current->toDateTimeString(),
                'balance'          => $runningBalance,
                'user_id'          => $account->user_id,
                'created_at'       => $now,
                'updated_at'       => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            MoneyBalance::upsert($chunk, ['transaction_date', 'money_account_id'], ['balance', 'user_id', 'updated_at']);
        }
    }
}
