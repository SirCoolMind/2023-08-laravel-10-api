<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Models\MoneyTransaction;

class MoneyTransferApiTest extends FinanceTestCase
{
    public function test_a_transfer_creates_mirrored_transactions_and_moves_the_balance()
    {
        $source = $this->account(name: 'Maybank');
        $target = $this->account(name: 'Tabung Haji');

        $response = $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '250.00',
            'transaction_date' => now()->toISOString(),
            'description'      => 'Savings',
            'source_account'   => ['id' => $source->id],
            'target_account'   => ['id' => $target->id],
        ])->assertOk();

        $response->assertJsonPath('data.amount', '250.00')
            ->assertJsonPath('data.source_transaction.type.id', 'EXPENSE')
            ->assertJsonPath('data.target_transaction.type.id', 'INCOME');

        $this->assertSame(2, MoneyTransaction::where('money_transfer_id', $response->json('data.id'))->count());

        $balances = collect($this->getJson('/api/finance/v2/dashboard/account-balance')->json('data'))->pluck('balance', 'name');
        $this->assertSame('-250.00', $balances['Maybank']);
        $this->assertSame('250.00', $balances['Tabung Haji']);
    }

    public function test_updating_a_transfer_updates_both_legs()
    {
        $source = $this->account(name: 'A');
        $target = $this->account(name: 'B');
        $other = $this->account(name: 'C');

        $id = $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '10.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $source->id],
            'target_account'   => ['id' => $target->id],
        ])->json('data.id');

        $this->putJson("/api/finance/v1/transfer/{$id}", [
            'amount'           => '40.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $source->id],
            'target_account'   => ['id' => $other->id],
        ])->assertOk()->assertJsonPath('data.target_account.name', 'C');

        $this->assertSame(2, MoneyTransaction::where('money_transfer_id', $id)->count());
        $this->assertDatabaseHas('money_transactions', ['money_transfer_id' => $id, 'money_account_id' => $other->id, 'amount' => 4000]);

        $balances = collect($this->getJson('/api/finance/v2/dashboard/account-balance')->json('data'))->pluck('balance', 'name');
        $this->assertSame('0.00', $balances['B']);
        $this->assertSame('40.00', $balances['C']);
    }

    public function test_deleting_a_transfer_removes_both_legs()
    {
        $id = $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '10.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $this->account(name: 'A')->id],
            'target_account'   => ['id' => $this->account(name: 'B')->id],
        ])->json('data.id');

        $this->deleteJson("/api/finance/v1/transfer/{$id}")->assertOk();

        $this->assertSame(0, MoneyTransaction::where('money_transfer_id', $id)->count());
        $this->assertDatabaseMissing('money_transfers', ['id' => $id]);
    }

    public function test_transfer_legs_cannot_be_edited_as_plain_transactions()
    {
        $id = $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '10.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $this->account(name: 'A')->id],
            'target_account'   => ['id' => $this->account(name: 'B')->id],
        ])->json('data.id');

        $leg = MoneyTransaction::where('money_transfer_id', $id)->first();

        $this->deleteJson("/api/finance/v1/transaction/{$leg->id}")->assertStatus(422);
        $this->assertNotSoftDeleted($leg);
    }

    public function test_source_and_target_must_differ_and_belong_to_the_user()
    {
        $account = $this->account();
        $theirs = $this->account(User::factory()->create(), 'Theirs');

        $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '10.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $account->id],
            'target_account'   => ['id' => $account->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['target_account.id']);

        $this->postJson('/api/finance/v1/transfer', [
            'amount'           => '10.00',
            'transaction_date' => now()->toISOString(),
            'source_account'   => ['id' => $account->id],
            'target_account'   => ['id' => $theirs->id],
        ])->assertStatus(422)->assertJsonValidationErrors(['target_account.id']);
    }
}
