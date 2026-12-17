<?php

namespace HafizRuslan\Finance\app\Jobs;

use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Support\AccountBalance;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DebounceFor;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

#[DebounceFor(3, maxWait: 30)]
#[Backoff(5)]
#[MaxExceptions(3)]
class ProcessAccountBalance implements ShouldQueueAfterCommit
{
    use Queueable;

    public string $startDate;

    public function __construct(public int $accountId, ?string $startDate = null)
    {
        $this->startDate = Carbon::parse($startDate ?? now())->toDateString();
    }

    public function debounceId(): string
    {
        return (string) $this->accountId;
    }

    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("finance-balance:{$this->accountId}"))->releaseAfter(5)->expireAfter(300),
        ];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    public function handle(): void
    {
        $account = MoneyAccount::find($this->accountId);
        $pending = AccountBalance::pendingFrom($this->accountId);

        // The account may have been deleted between dispatch and handling.
        if (!$account) {
            AccountBalance::clearPending($this->accountId, $pending);

            return;
        }

        $from = $pending !== null && $pending < $this->startDate ? $pending : $this->startDate;

        AccountBalance::rebuild($account, $from);
        AccountBalance::clearPending($this->accountId, $pending);

        Log::debug('Finance balance rebuilt', ['account_id' => $this->accountId, 'from' => $from]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Finance balance rebuild failed', [
            'account_id' => $this->accountId,
            'from'       => $this->startDate,
            'error'      => $exception?->getMessage(),
        ]);
    }
}
