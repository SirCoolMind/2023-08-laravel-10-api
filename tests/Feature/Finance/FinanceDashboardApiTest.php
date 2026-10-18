<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Support\Carbon;

class FinanceDashboardApiTest extends FinanceTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_summary_totals_the_month_without_transfers_or_other_users()
    {
        Carbon::setTestNow('2026-10-19 12:00:00');

        $maybank = $this->account(name: 'Maybank');
        $wallet = $this->account(name: 'Wallet');
        $salary = $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);
        $food = $this->category(name: 'Food');
        $bills = $this->category(name: 'Bills');

        $this->transaction($maybank, $salary, 5000_00, '2026-10-01 09:00:00');
        $this->transaction($maybank, $bills, 300_00, '2026-10-05 10:00:00');
        $this->transaction($wallet, $food, 25_50, '2026-10-18 13:00:00');
        $this->transaction($wallet, $food, 10_00, '2026-09-30 13:00:00');

        $stranger = User::factory()->create();
        $this->transaction($this->account($stranger, 'Theirs'), $this->category($stranger), 999_00, '2026-10-10 10:00:00');

        $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '100.00',
            'transaction_date' => '2026-10-02T02:00:00.000Z',
            'source_account'   => ['id' => $maybank->id],
            'target_account'   => ['id' => $wallet->id],
        ])->assertOk();

        $response = $this->getJson('/api/finance/v2/dashboard/summary?month=2026-10')->assertOk();

        $response->assertJsonPath('data.month', '2026-10')
            ->assertJsonPath('data.total_income', '5000.00')
            ->assertJsonPath('data.total_expense', '325.50')
            ->assertJsonPath('data.net', '4674.50')
            ->assertJsonPath('data.transaction_count', 3)
            ->assertJsonPath('data.expense_by_category.0.name', 'Bills')
            ->assertJsonPath('data.expense_by_category.1.amount', '25.50')
            ->assertJsonCount(31, 'data.daily')
            ->assertJsonPath('data.daily.17.expense', '25.50')
            ->assertJsonCount(6, 'data.trend')
            ->assertJsonPath('data.trend.4.expense', '10.00')
            ->assertJsonPath('data.net_worth', '4664.50');

        $accounts = collect($response->json('data.accounts'))->pluck('balance', 'name');
        $this->assertSame('4600.00', $accounts['Maybank']);
        $this->assertSame('64.50', $accounts['Wallet']);
        $this->assertCount(6, $response->json('data.recent_transactions'));
    }

    public function test_transfer_legs_keep_the_local_date()
    {
        $source = $this->account(name: 'Maybank');
        $target = $this->account(name: 'Wallet');

        // 07:30 in Kuala Lumpur on 1 Oct is still 30 Sep in UTC.
        $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '50.00',
            'transaction_date' => '2026-09-30T23:30:00.000Z',
            'source_account'   => ['id' => $source->id],
            'target_account'   => ['id' => $target->id],
        ])->assertOk();

        MoneyTransaction::whereNotNull('money_transfer_id')->get()->each(
            fn (MoneyTransaction $leg) => $this->assertSame('2026-10-01', $leg->getTransactionDateInYmd())
        );
    }

    public function test_iso_date_filters_are_read_in_the_app_timezone()
    {
        $account = $this->account(name: 'Wallet');
        $food = $this->category(name: 'Food');

        $this->transaction($account, $food, 10_00, '2026-09-30 20:00:00')->forceFill(['description' => 'September supper'])->save();
        $this->transaction($account, $food, 12_00, '2026-10-01 07:00:00')->forceFill(['description' => 'October breakfast'])->save();

        // Midnight 1 Oct in Kuala Lumpur, as the date picker sends it.
        $query = http_build_query(['filter' => ['start_date' => '2026-09-30T16:00:00.000Z', 'end_date' => '2026-10-01T15:59:59.000Z']]);

        $this->getJson("/api/finance/v2/transaction?{$query}")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.description', 'October breakfast')
            ->assertJsonPath('total_expense', '12.00');

        $this->getJson('/api/finance/v2/transaction?filter[start_date]=2026-09-01&filter[end_date]=2026-10-31&filter[search]=wall')
            ->assertJsonCount(2, 'data');
    }

    public function test_the_category_must_match_the_transaction_type()
    {
        $salary = $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);

        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($this->account(), $salary, [
            'type' => ['id' => FinanceTypeEnum::EXPENSE->value],
        ]))->assertStatus(422)->assertJsonValidationErrors(['money_category.id']);
    }

    public function test_dates_outside_the_timestamp_range_are_rejected()
    {
        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($this->account(), $this->category(), [
            'transaction_date' => '2040-01-01T00:00:00.000Z',
        ]))->assertStatus(422)->assertJsonValidationErrors(['transaction_date']);
    }

    private function transaction($account, $category, int $cents, string $date): MoneyTransaction
    {
        $transaction = new MoneyTransaction();
        $transaction->amount = $cents;
        $transaction->transaction_date = Carbon::parse($date);
        $transaction->money_account_id = $account->id;
        $transaction->money_category_id = $category->id;
        $transaction->type = $category->type;
        $transaction->user_id = $account->user_id;
        $transaction->save();

        return $transaction;
    }
}
