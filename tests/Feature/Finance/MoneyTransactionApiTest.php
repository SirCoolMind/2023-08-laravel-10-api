<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Models\MoneyTransaction;

class MoneyTransactionApiTest extends FinanceTestCase
{
    public function test_it_creates_a_transaction_and_stores_the_amount_in_cents()
    {
        $account = $this->account();
        $category = $this->category();
        $subCategory = $this->subCategory($category);

        $response = $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($account, $category, [
            'amount'            => '1,234.50',
            'money_subcategory' => ['id' => $subCategory->id],
        ]));

        $response->assertOk()
            ->assertJsonPath('data.amount', '1234.50')
            ->assertJsonPath('data.money_account.name', 'Maybank')
            ->assertJsonPath('data.money_subcategory.name', 'Lunch')
            ->assertJsonPath('data.type.id', 'EXPENSE');

        $this->assertDatabaseHas('money_transactions', [
            'amount'  => 123450,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_validation_errors_return_422_with_field_keys()
    {
        $response = $this->postJson('/api/finance/v1/transaction', [
            'amount' => 'abc',
            'type'   => ['id' => 'NOPE'],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['amount', 'transaction_date', 'type.id', 'money_account.id', 'money_category.id']);
    }

    public function test_it_rejects_accounts_and_categories_of_other_users()
    {
        $stranger = User::factory()->create();

        $response = $this->postJson('/api/finance/v1/transaction', $this->transactionPayload(
            $this->account($stranger),
            $this->category($stranger),
        ));

        $response->assertStatus(422)->assertJsonValidationErrors(['money_account.id', 'money_category.id']);
        $this->assertDatabaseCount('money_transactions', 0);
    }

    public function test_it_rejects_a_sub_category_from_another_category()
    {
        $category = $this->category();
        $otherSubCategory = $this->subCategory($this->category(name: 'Transport'));

        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($this->account(), $category, [
            'money_subcategory' => ['id' => $otherSubCategory->id],
        ]))->assertStatus(422)->assertJsonValidationErrors(['money_subcategory.id']);
    }

    public function test_users_cannot_see_or_change_each_others_transactions()
    {
        $stranger = User::factory()->create();
        $theirs = $this->makeTransaction($this->account($stranger), $this->category($stranger), 5000);
        $mine = $this->makeTransaction($this->account(), $this->category(), 1000);

        $this->getJson('/api/finance/v1/transaction')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);

        $this->getJson("/api/finance/v1/transaction/{$theirs->id}")->assertNotFound();
        $this->putJson("/api/finance/v1/transaction/{$theirs->id}", [])->assertNotFound();
        $this->deleteJson("/api/finance/v1/transaction/{$theirs->id}")->assertNotFound();

        $this->getJson('/api/finance/v2/transaction')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('total_expense', '10.00');

        $this->assertNotSoftDeleted($theirs);
    }

    public function test_balances_are_recalculated_on_create_and_delete()
    {
        $account = $this->account();
        $income = $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);
        $expense = $this->category();

        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($account, $income, [
            'amount'           => '100.00',
            'transaction_date' => now()->subDays(2)->toISOString(),
        ]))->assertOk();

        $expenseId = $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($account, $expense, [
            'amount' => '30.00',
        ]))->assertOk()->json('data.id');

        $this->getJson('/api/finance/v2/dashboard/account-balance')
            ->assertOk()
            ->assertJsonPath('account_status', 1)
            ->assertJsonPath('data.0.name', 'Maybank')
            ->assertJsonPath('data.0.balance', '70.00');

        $this->deleteJson("/api/finance/v1/transaction/{$expenseId}")->assertOk();

        $this->getJson('/api/finance/v2/dashboard/account-balance')
            ->assertJsonPath('data.0.balance', '100.00');
    }

    public function test_early_morning_transactions_count_on_their_local_day()
    {
        $account = $this->account();
        $income = $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);

        // 07:00 in Kuala Lumpur is still "yesterday" in UTC.
        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($account, $income, [
            'amount'           => '50.00',
            'transaction_date' => now()->startOfDay()->addHours(7)->toISOString(),
        ]))->assertOk();

        $this->getJson('/api/finance/v2/dashboard/account-balance')
            ->assertJsonPath('data.0.balance', '50.00');
    }

    public function test_dashboard_reports_when_no_accounts_exist()
    {
        $this->getJson('/api/finance/v2/dashboard/account-balance')
            ->assertOk()
            ->assertJsonPath('account_status', 2);
    }

    private function makeTransaction($account, $category, int $cents): MoneyTransaction
    {
        $transaction = new MoneyTransaction();
        $transaction->amount = $cents;
        $transaction->transaction_date = now();
        $transaction->money_account_id = $account->id;
        $transaction->money_category_id = $category->id;
        $transaction->type = $category->type;
        $transaction->user_id = $account->user_id;
        $transaction->save();

        return $transaction;
    }
}
