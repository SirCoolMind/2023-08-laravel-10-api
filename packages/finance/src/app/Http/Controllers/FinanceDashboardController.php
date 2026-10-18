<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Money;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Http\Resources\DashboardAccountBalanceResource;
use HafizRuslan\Finance\app\Http\Resources\MoneyTransactionV2Resource;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyBalance;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinanceDashboardController extends Controller
{
    public function transactionListing()
    {
        $search = request()->input('filter.search') ?? request()->input('q');
        $startDate = request()->input('filter.start_date');
        $endDate = request()->input('filter.end_date');

        // Default to the current month.
        $startDate = $startDate ? $this->localDate($startDate)->startOfDay() : now()->startOfMonth();
        $endDate = $endDate ? $this->localDate($endDate)->endOfDay() : $startDate->clone()->endOfMonth();

        $records = MoneyTransaction::ownedBy()
            ->with(['moneyCategory', 'moneySubCategory', 'moneyAccount'])
            ->whereBetween('transaction_date', [$startDate, $endDate])
            ->when($search, function ($query) use ($search) {
                $query->where(fn ($query) => $query
                    ->where('description', 'like', "%{$search}%")
                    ->orWhereHas('moneyCategory', fn ($category) => $category->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('moneySubCategory', fn ($subCategory) => $subCategory->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('moneyAccount', fn ($account) => $account->where('name', 'like', "%{$search}%")));
            })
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
     * One-call overview for the home dashboard: the month's totals, spending by category,
     * daily movement, a six month trend, current account balances and the latest entries.
     *
     * Transfers between the user's own accounts are left out of income and expense.
     */
    public function summary()
    {
        $month = request()->input('month');
        $start = preg_match('/^\d{4}-\d{2}$/', (string) $month)
            ? Carbon::createFromFormat('Y-m-d', "{$month}-01")->startOfDay()
            : now()->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $trendStart = $start->copy()->subMonthsNoOverflow(5)->startOfMonth();

        $rows = MoneyTransaction::ownedBy()
            ->whereNull('money_transfer_id')
            ->whereBetween('transaction_date', [$trendStart, $end])
            ->get(['transaction_date', 'type', 'amount', 'money_category_id'])
            ->map(fn (MoneyTransaction $txn) => [
                'date'        => Carbon::parse($txn->getRawOriginal('transaction_date')),
                'income'      => $txn->type === FinanceTypeEnum::INCOME,
                'amount'      => (int) $txn->amount,
                'category_id' => $txn->money_category_id,
            ]);

        $inMonth = $rows->filter(fn ($row) => $row['date']->between($start, $end));
        $income = $inMonth->where('income', true)->sum('amount');
        $expense = $inMonth->where('income', false)->sum('amount');

        $categoryNames = MoneyCategory::ownedBy()->pluck('name', 'id');
        $byCategory = $inMonth->where('income', false)
            ->groupBy('category_id')
            ->map(fn ($items, $categoryId) => [
                'name'   => $categoryNames[$categoryId] ?? __('Uncategorised'),
                'amount' => $items->sum('amount'),
            ])
            ->sortByDesc('amount')
            ->values();

        $daily = [];
        for ($day = $start->copy(); $day <= $end; $day->addDay()) {
            $items = $inMonth->filter(fn ($row) => $row['date']->isSameDay($day));
            $daily[] = [
                'date'    => $day->toDateString(),
                'income'  => Money::fromCents($items->where('income', true)->sum('amount')),
                'expense' => Money::fromCents($items->where('income', false)->sum('amount')),
            ];
        }

        $trend = [];
        for ($m = $trendStart->copy(); $m <= $start; $m->addMonthNoOverflow()) {
            $items = $rows->filter(fn ($row) => $row['date']->isSameMonth($m));
            $trend[] = [
                'month'   => $m->format('Y-m'),
                'label'   => $m->format('M'),
                'income'  => Money::fromCents($items->where('income', true)->sum('amount')),
                'expense' => Money::fromCents($items->where('income', false)->sum('amount')),
            ];
        }

        $signedAmount = DB::raw("SUM(CASE WHEN type = '".FinanceTypeEnum::INCOME->value."' THEN amount ELSE -amount END) as balance");
        $balances = MoneyTransaction::ownedBy()
            ->where('transaction_date', '<=', now())
            ->groupBy('money_account_id')
            ->select('money_account_id', $signedAmount)
            ->pluck('balance', 'money_account_id');

        $accounts = MoneyAccount::ownedBy()->orderBy('name')->get(['id', 'name'])
            ->map(fn (MoneyAccount $account) => [
                'id'      => $account->id,
                'name'    => $account->name,
                'balance' => (int) ($balances[$account->id] ?? 0),
            ]);

        $recent = MoneyTransaction::ownedBy()
            ->with(['moneyCategory', 'moneySubCategory', 'moneyAccount'])
            ->where('transaction_date', '<=', now())
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->limit(6)
            ->get();

        return response()->json([
            'data' => [
                'month'               => $start->format('Y-m'),
                'start_date'          => $start->toDateString(),
                'end_date'            => $end->toDateString(),
                'total_income'        => Money::fromCents($income),
                'total_expense'       => Money::fromCents($expense),
                'net'                 => Money::fromCents($income - $expense),
                'transaction_count'   => $inMonth->count(),
                'expense_by_category' => $byCategory->map(fn ($item) => [...$item, 'amount' => Money::fromCents($item['amount'])]),
                'daily'               => $daily,
                'trend'               => $trend,
                'net_worth'           => Money::fromCents($accounts->sum('balance')),
                'accounts'            => $accounts->map(fn ($account) => [...$account, 'balance' => Money::fromCents($account['balance'])]),
                'recent_transactions' => MoneyTransactionV2Resource::collection($recent),
            ],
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
