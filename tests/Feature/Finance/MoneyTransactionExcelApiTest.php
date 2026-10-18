<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use Illuminate\Http\UploadedFile;
use Laravel\Passport\Passport;

class MoneyTransactionExcelApiTest extends FinanceTestCase
{
    public function test_upload_review_and_accept_a_batch()
    {
        $account = $this->account(name: 'Maybank');
        $food = $this->category(name: 'Food');
        $this->subCategory($food, 'Lunch');
        $this->category(name: 'Salary', type: FinanceTypeEnum::INCOME);

        // A stranger's account with the same name must never be used.
        $this->account(User::factory()->create(), 'Unknown Bank');

        $batchNo = $this->uploadCsv([
            [now()->toDateString(), '1,200.50', 'income', 'Pay', 'maybank', 'SALARY', ''],
            [now()->toDateString(), '15.00', 'EXPENSE', 'Nasi', 'Maybank', 'food', 'lunch'],
            [now()->toDateString(), '9.00', 'EXPENSE', 'Typo', 'Unknown Bank', 'Food', ''],
        ]);

        $this->getJson("/api/finance/v1/transaction-excel/batch/{$batchNo}")
            ->assertOk()
            ->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.valid', 2)
            ->assertJsonPath('summary.invalid', 1);

        $this->postJson("/api/finance/v1/transaction-excel/batch/{$batchNo}/accept")
            ->assertOk()
            ->assertJsonPath('imported_count', 2);

        $this->assertDatabaseHas('money_transactions', ['amount' => 120050, 'type' => 'INCOME', 'money_account_id' => $account->id]);
        $this->assertDatabaseHas('money_transactions', ['amount' => 1500, 'type' => 'EXPENSE', 'money_category_id' => $food->id]);
        $this->assertDatabaseCount('money_transaction_excel_batches', 0);

        $this->getJson('/api/finance/v2/dashboard/account-balance')->assertJsonPath('data.0.balance', '1185.50');
    }

    public function test_fixing_an_invalid_row_revalidates_it()
    {
        $this->account(name: 'Maybank');
        $this->category(name: 'Food');

        $batchNo = $this->uploadCsv([[now()->toDateString(), '15.00', 'EXPENSE', 'Nasi', 'Maybnk', 'Food', '']]);
        $row = $this->getJson("/api/finance/v1/transaction-excel/batch/{$batchNo}")->json('data.0');

        $this->assertFalse($row['is_valid']);
        $this->assertStringContainsString("Account 'Maybnk' not found", $row['error_message']);

        $this->putJson("/api/finance/v1/transaction-excel/batch/{$batchNo}/record/{$row['id']}", [
            'transaction_date'    => now()->toDateString(),
            'amount'              => '15.00',
            'type'                => 'EXPENSE',
            'money_account_name'  => 'Maybank',
            'money_category_name' => 'Food',
        ])->assertOk()->assertJsonPath('data.is_valid', true);
    }

    public function test_batches_are_private()
    {
        $this->account(name: 'Maybank');
        $this->category(name: 'Food');
        $batchNo = $this->uploadCsv([[now()->toDateString(), '15.00', 'EXPENSE', 'Nasi', 'Maybank', 'Food', '']]);

        Passport::actingAs(User::factory()->create());

        $this->getJson('/api/finance/v1/transaction-excel/batches')->assertJsonCount(0, 'data');
        $this->getJson("/api/finance/v1/transaction-excel/batch/{$batchNo}")->assertNotFound();
        $this->postJson("/api/finance/v1/transaction-excel/batch/{$batchNo}/accept")->assertStatus(400);
        $this->postJson("/api/finance/v1/transaction-excel/batch/{$batchNo}/reject")->assertNotFound();
        $this->assertDatabaseCount('money_transaction_excel_batches', 1);
    }

    private function uploadCsv(array $rows): string
    {
        $lines = ['Date (YYYY-MM-DD),Amount,Type (INCOME/EXPENSE),Description,Account Name,Category Name,Subcategory Name (Optional)'];
        foreach ($rows as $row) {
            $lines[] = implode(',', array_map(fn ($cell) => str_contains($cell, ',') ? "\"{$cell}\"" : $cell, $row));
        }

        $file = UploadedFile::fake()->createWithContent('import.csv', implode("\n", $lines));

        return $this->post('/api/finance/v1/transaction-excel/upload', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->json('batch_no');
    }
}
