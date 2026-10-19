<?php

namespace HafizRuslan\Finance\app\Support;

use Carbon\CarbonInterface;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Jobs\ProcessAccountBalance;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyBalance;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Daily closing balances (money_balances) of an account.
 *
 * Anything that changes transactions calls recalculate(). It records the earliest affected date per account
 * and queues a debounced ProcessAccountBalance job, so a burst of changes (an Excel import, both legs of a
 * transfer, a few quick edits) ends in one rebuild that starts from the earliest date any of them touched.
 */
class AccountBalance
{
    private const PENDING_TTL_SECONDS = 86400;

    /**
     * Queue a rebuild of the given account(s) from the given date.
     *
     * @param  int|array<int|null>|null  $accountIds
     */
    public static function recalculate(int|array|null $accountIds, CarbonInterface|string|null $from): void
    {
        $from = self::toDate($from);

        foreach (array_unique(array_filter((array) $accountIds)) as $accountId) {
            self::rememberEarliest((int) $accountId, $from);

            ProcessAccountBalance::dispatch((int) $accountId, $from);
        }
    }

    /**
     * The earliest start date still waiting for a rebuild of this account, if any.
     */
    public static function pendingFrom(int $accountId): ?string
    {
        return Cache::get(self::pendingKey($accountId));
    }

    /**
     * Forget the pending date once a rebuild covered it, unless a newer, earlier change arrived meanwhile.
     */
    public static function clearPending(int $accountId, ?string $covered): void
    {
        if ($covered === null) {
            return;
        }

        self::withLock($accountId, function () use ($accountId, $covered) {
            if (Cache::get(self::pendingKey($accountId)) === $covered) {
                Cache::forget(self::pendingKey($accountId));
            }
        });
    }

    /**
     * Rebuild every account right away (used by data repairs and the demo seeder).
     */
    public static function rebuildAll(CarbonInterface|string $from): void
    {
        MoneyAccount::query()->each(fn (MoneyAccount $account) => self::rebuild($account, $from));
    }

    /**
     * Write one closing balance per day from the given date until today.
     */
    public static function rebuild(MoneyAccount $account, CarbonInterface|string $from): void
    {
        $startDate = Carbon::parse(self::toDate($from))->startOfDay();
        $signedAmount = DB::raw("CASE WHEN type = '".FinanceTypeEnum::INCOME->value."' THEN amount ELSE -amount END");

        // Opening balance: everything before the start date, summed in the database.
        $runningBalance = (int) MoneyTransaction::query()
            ->where('money_account_id', $account->id)
            ->where('transaction_date', '<', $startDate)
            ->sum($signedAmount);

        // Net movement per day from the start date onward.
        $dailyMovement = MoneyTransaction::query()
            ->where('money_account_id', $account->id)
            ->where('transaction_date', '>=', $startDate)
            ->get(['transaction_date', 'type', 'amount'])
            ->groupBy(fn (MoneyTransaction $txn) => Carbon::parse($txn->getRawOriginal('transaction_date'))->toDateString())
            ->map(fn ($txns) => $txns->sum(fn (MoneyTransaction $txn) => $txn->type === FinanceTypeEnum::INCOME ? $txn->amount : -$txn->amount));

        $rows = [];
        $now = now()->toDateTimeString();
        $end = now()->endOfDay();

        for ($current = $startDate->copy(); $current <= $end; $current->addDay()) {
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

        DB::transaction(function () use ($rows) {
            foreach (array_chunk($rows, 500) as $chunk) {
                MoneyBalance::upsert($chunk, ['transaction_date', 'money_account_id'], ['balance', 'user_id', 'updated_at']);
            }
        });
    }

    private static function rememberEarliest(int $accountId, string $from): void
    {
        self::withLock($accountId, function () use ($accountId, $from) {
            $pending = Cache::get(self::pendingKey($accountId));

            if ($pending === null || $from < $pending) {
                Cache::put(self::pendingKey($accountId), $from, self::PENDING_TTL_SECONDS);
            }
        });
    }

    private static function withLock(int $accountId, \Closure $callback): mixed
    {
        return Cache::lock(self::pendingKey($accountId).':lock', 10)->block(5, $callback);
    }

    private static function pendingKey(int $accountId): string
    {
        return "finance:balance-pending-from:{$accountId}";
    }

    private static function toDate(CarbonInterface|string|null $value): string
    {
        return ($value === null ? now() : Carbon::parse($value))->toDateString();
    }
}
