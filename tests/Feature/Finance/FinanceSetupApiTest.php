<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;

class FinanceSetupApiTest extends FinanceTestCase
{
    public function test_account_names_are_unique_per_user_only()
    {
        $this->account(User::factory()->create(), 'Maybank');

        $this->postJson('/api/finance/v1/admin/money-account', ['name' => 'Maybank'])->assertOk();
        $this->postJson('/api/finance/v1/admin/money-account', ['name' => 'Maybank'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);
    }

    public function test_accounts_with_transactions_cannot_be_deleted()
    {
        $account = $this->account();
        $category = $this->category();

        $this->postJson('/api/finance/v1/transaction', $this->transactionPayload($account, $category))->assertOk();

        $this->deleteJson("/api/finance/v1/admin/money-account/{$account->id}")->assertStatus(422);
        $this->assertDatabaseHas('money_accounts', ['id' => $account->id]);
    }

    public function test_new_accounts_show_up_in_the_lookup_immediately()
    {
        $this->getJson('/api/finance/v1/lookup/get-accounts')->assertJsonCount(0, 'data');

        $this->postJson('/api/finance/v1/admin/money-account', ['name' => 'CIMB'])->assertOk();

        $this->getJson('/api/finance/v1/lookup/get-accounts')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'CIMB');
    }

    public function test_category_sub_categories_are_synced_and_lookups_refresh()
    {
        $id = $this->postJson('/api/finance/v1/admin/money-category', [
            'name'           => 'Food',
            'type'           => ['id' => 'EXPENSE'],
            'sub_categories' => [['name' => 'Breakfast'], ['name' => 'Lunch']],
        ])->assertOk()->assertJsonCount(2, 'data.sub_categories')->json('data.id');

        // Warm the cache, then change the sub categories.
        $this->getJson("/api/finance/v1/lookup/get-sub-categories?type_income_expense=EXPENSE&money_category_id={$id}")
            ->assertJsonCount(2, 'data');

        $lunchId = collect($this->getJson("/api/finance/v1/admin/money-category/{$id}")->json('data.sub_categories'))
            ->firstWhere('name', 'Lunch')['id'];

        $this->putJson("/api/finance/v1/admin/money-category/{$id}", [
            'name'           => 'Food',
            'type'           => ['id' => 'EXPENSE'],
            'sub_categories' => [['id' => $lunchId, 'name' => 'Lunch'], ['name' => 'Dinner']],
        ])->assertOk();

        $names = collect($this->getJson("/api/finance/v1/lookup/get-sub-categories?type_income_expense=EXPENSE&money_category_id={$id}")->json('data'))
            ->pluck('name')->sort()->values()->all();

        $this->assertSame(['Dinner', 'Lunch'], $names);
    }

    public function test_the_same_category_name_is_allowed_for_income_and_expense()
    {
        $this->category(name: 'Transfer', type: FinanceTypeEnum::EXPENSE);

        $this->postJson('/api/finance/v1/admin/money-category', [
            'name' => 'Transfer',
            'type' => ['id' => 'INCOME'],
        ])->assertOk();
    }

    public function test_setup_records_of_other_users_are_hidden()
    {
        $stranger = User::factory()->create();
        $account = $this->account($stranger);
        $category = $this->category($stranger);

        $this->getJson('/api/finance/v1/admin/money-account')->assertJsonCount(0, 'data');
        $this->getJson('/api/finance/v1/admin/money-category')->assertJsonCount(0, 'data');
        $this->getJson("/api/finance/v1/admin/money-account/{$account->id}")->assertNotFound();
        $this->deleteJson("/api/finance/v1/admin/money-category/{$category->id}")->assertNotFound();
        $this->getJson('/api/finance/v1/lookup/get-categories?type_income_expense=EXPENSE')->assertJsonCount(0, 'data');
    }

    public function test_rows_per_page_minus_one_returns_everything()
    {
        foreach (range(1, 20) as $i) {
            $this->account(name: "Account {$i}");
        }

        $this->getJson('/api/finance/v1/admin/money-account?rows_per_page=-1')
            ->assertOk()
            ->assertJsonCount(20, 'data');
    }
}
