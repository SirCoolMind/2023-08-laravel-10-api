<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Money;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Http\Resources\DashboardAccountBalanceResource;
use HafizRuslan\Finance\app\Http\Resources\MoneyTransactionV2Resource;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyBalance;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Support\Carbon;

class FinanceDashboardController extends Controller
{
    public function transactionListing()
    {
        $search = request()->input('filter.search') ?? request()->input('q');
        $startDate = request()->input('filter.start_date');
        $endDate = request()->input('filter.end_date');

        // Default to the current month.
        $startDate = $startDate ? Carbon::parse($startDate)->startOfDay() : now()->startOfMonth();
        $endDate = $endDate ? Carbon::parse($endDate)->endOfDay() : $startDate->clone()->endOfMonth();

        $records = MoneyTransaction::ownedBy()
            ->with(['moneyCategory', 'moneySubCategory', 'moneyAccount'])
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->when($search, fn ($query) => $query->where('description', 'like', "%{$search}%"))
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $totals = $records->groupBy(fn (MoneyTransaction $txn) => $txn->type?->value)
            ->map(fn ($items) => $items->sum('amount'));

        return MoneyTransactionV2Resource::collection($records)
            ->additional([
                'total_expense' => Money::fromCents($totals[FinanceTypeEnum::EXPENSE->value] ?? 0),
                'total_income'  => Money::fromCents($totals[FinanceTypeEnum::INCOME->value] ?? 0),
                'start_date'    => $startDate->toISOString(),
                'end_date'      => $endDate->toISOString(),
            ]);
    }

    /**
     * Return today's balance for each account, with a status.
     *
     * Status:
     * 1 - okay
     * 2 - no accounts created
     * 3 - balance not yet generated
     */
    public function accountBalanceListing()
    {
        $accountIds = MoneyAccount::ownedBy()->pluck('id');

        $records = MoneyBalance::query()
            ->with('moneyAccount')
            ->whereIn('money_balances.money_account_id', $accountIds)
            ->whereDate('money_balances.transaction_date', now()->toDateString())
            ->join('money_accounts', 'money_balances.money_account_id', '=', 'money_accounts.id')
            ->orderBy('money_accounts.name')
            ->select('money_balances.*')
            ->get();

        [$status, $description] = match (true) {
            $accountIds->isEmpty() => [2, __('No accounts created')],
            $records->isEmpty()    => [3, __('Balance not yet generated for today')],
            default                => [1, false],
        };

        return DashboardAccountBalanceResource::collection($records)
            ->additional([
                'account_status'             => $status,
                'account_status_description' => $description,
            ]);
    }
}
