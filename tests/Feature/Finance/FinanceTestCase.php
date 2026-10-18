<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneySubCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;
use Tests\TestCase;

abstract class FinanceTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        Passport::actingAs($this->user);
    }

    protected function account(?User $owner = null, string $name = 'Maybank'): MoneyAccount
    {
        return MoneyAccount::create(['name' => $name, 'user_id' => ($owner ?? $this->user)->id]);
    }

    protected function category(?User $owner = null, string $name = 'Food', FinanceTypeEnum $type = FinanceTypeEnum::EXPENSE): MoneyCategory
    {
        return MoneyCategory::create(['name' => $name, 'type' => $type, 'user_id' => ($owner ?? $this->user)->id]);
    }

    protected function subCategory(MoneyCategory $category, string $name = 'Lunch'): MoneySubCategory
    {
        $subCategory = new MoneySubCategory();
        $subCategory->money_category_id = $category->id;
        $subCategory->name = $name;
        $subCategory->user_id = $category->user_id;
        $subCategory->save();

        return $subCategory;
    }

    /**
     * Payload in the same shape the SPA sends.
     */
    protected function transactionPayload(MoneyAccount $account, MoneyCategory $category, array $overrides = []): array
    {
        return array_replace_recursive([
            'amount'           => '12.50',
            'transaction_date' => now()->toISOString(),
            'description'      => 'Nasi lemak',
            'type'             => ['id' => $category->type->value],
            'money_account'    => ['id' => $account->id],
            'money_category'   => ['id' => $category->id],
        ], $overrides);
    }
}
