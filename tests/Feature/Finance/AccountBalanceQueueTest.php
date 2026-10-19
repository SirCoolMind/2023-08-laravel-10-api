<?php

namespace Tests\Feature\Finance;

use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Jobs\ProcessAccountBalance;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyBalance;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use HafizRuslan\Finance\app\Support\AccountBalance;
use Illuminate\Queue\Events\JobDebounced;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/**
 * Balance rebuilds on a real (database) queue: debouncing, the earliest pending date and the per-account lock.
 */
class AccountBalanceQueueTest extends FinanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
    }

    public function test_a_burst_of_changes_runs_one_rebuild_from_the_earliest_date()
    {
        $account = $this->account();
        $this->income($account, 100_00, now()->subDays(12));

        $processed = 0;
        $debounced = 0;
        Event::listen(JobProcessed::class, function () use (&$processed) {
            $processed++;
        });
        Event::listen(JobDebounced::class, function () use (&$debounced) {
            $debounced++;
        });

        AccountBalance::recalculate($account->id, now()->subDays(10));
        AccountBalance::recalculate($account->id, now()->subDays(12));
        AccountBalance::recalculate($account->id, now()->subDays(2));

        $this->assertSame(3, DB::table('jobs')->count());
        $this->assertSame(now()->subDays(12)->toDateString(), AccountBalance::pendingFrom($account->id));

        $this->travel(10)->seconds();
        $this->work();

        // Superseded jobs are deleted without running, and still count as processed by the worker.
        $this->assertSame(2, $debounced, 'the two superseded jobs are dropped');
        $this->assertSame(1, $processed - $debounced, 'only the last job rebuilds');
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertNull(AccountBalance::pendingFrom($account->id));

        // The surviving job was dispatched for 2 days ago but covered the earliest change (12 days ago).
        $first = MoneyBalance::where('money_account_id', $account->id)->orderBy('transaction_date')->first();
        $this->assertSame(now()->subDays(12)->toDateString(), substr($first->getRawOriginal('transaction_date'), 0, 10));
        $this->assertSame(100_00, (int) $first->getRawOriginal('balance'));
    }

    public function test_an_overlapping_rebuild_waits_for_the_running_one()
    {
        $account = $this->account();
        $this->income($account, 50_00, now()->subDay());

        AccountBalance::recalculate($account->id, now()->subDay());
        $this->travel(10)->seconds();

        $running = Cache::lock('laravel-queue-overlap:'.ProcessAccountBalance::class.":finance-balance:{$account->id}", 300);
        $this->assertTrue($running->get());

        $this->work();
        $this->assertSame(1, DB::table('jobs')->count(), 'released back to the queue');
        $this->assertSame(0, MoneyBalance::count());

        $running->release();
        $this->travel(10)->seconds();
        $this->work();

        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->assertGreaterThan(0, MoneyBalance::where('money_account_id', $account->id)->count());
    }

    public function test_a_change_that_arrives_during_a_rebuild_is_not_lost()
    {
        Queue::fake();
        $account = $this->account();

        AccountBalance::recalculate($account->id, '2026-10-10');
        $coveredByRunningJob = AccountBalance::pendingFrom($account->id);

        // An earlier change lands while that job is still rebuilding.
        AccountBalance::recalculate($account->id, '2026-10-01');
        AccountBalance::clearPending($account->id, $coveredByRunningJob);

        $this->assertSame('2026-10-01', AccountBalance::pendingFrom($account->id));
        Queue::assertPushed(ProcessAccountBalance::class, 2);
    }

    public function test_a_job_for_a_deleted_account_just_clears_its_pending_date()
    {
        Queue::fake();
        $account = $this->account();
        AccountBalance::recalculate($account->id, now()->subDays(3));
        $account->delete();

        (new ProcessAccountBalance($account->id, now()->toDateString()))->handle();

        $this->assertNull(AccountBalance::pendingFrom($account->id));
        $this->assertSame(0, MoneyBalance::count());
    }

    public function test_one_rebuild_per_account_at_a_time()
    {
        $job = new ProcessAccountBalance(7, '2026-10-01');

        [$middleware] = $job->middleware();

        $this->assertInstanceOf(WithoutOverlapping::class, $middleware);
        $this->assertSame('finance-balance:7', $middleware->key);
        $this->assertSame('7', $job->debounceId());
        $this->assertTrue($job->retryUntil() > now()->addMinutes(10));
    }

    public function test_the_daily_command_queues_every_account()
    {
        Queue::fake();
        $this->account(name: 'Maybank');
        $this->account(name: 'CIMB');

        $this->artisan('finance-balance:daily')->assertSuccessful();

        Queue::assertPushed(ProcessAccountBalance::class, 2);
        Queue::assertPushed(ProcessAccountBalance::class, fn (ProcessAccountBalance $job) => $job->startDate === now()->toDateString());
    }

    private function income(MoneyAccount $account, int $cents, $date): void
    {
        $category = $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);

        MoneyTransaction::forceCreate([
            'amount'            => $cents,
            'transaction_date'  => $date,
            'type'              => FinanceTypeEnum::INCOME,
            'money_account_id'  => $account->id,
            'money_category_id' => $category->id,
            'user_id'           => $this->user->id,
        ]);
    }

    private function work(): void
    {
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0]);
    }
}
