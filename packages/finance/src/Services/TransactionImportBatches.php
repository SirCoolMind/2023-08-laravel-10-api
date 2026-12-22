<?php

namespace HafizRuslan\Finance\Services;

use App\Support\Money;
use HafizRuslan\Finance\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\Imports\MoneyTransactionBatchImport;
use HafizRuslan\Finance\Models\MoneyAccount;
use HafizRuslan\Finance\Models\MoneyCategory;
use HafizRuslan\Finance\Models\MoneyTransaction;
use HafizRuslan\Finance\Models\MoneyTransactionExcelBatch;
use HafizRuslan\Finance\Support\AccountBalance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class TransactionImportBatches
{
    public function import(UploadedFile $file): string
    {
        $batchNo = (string) Str::uuid();

        Excel::import(new MoneyTransactionBatchImport($batchNo, Auth::id()), $file);

        return $batchNo;
    }

    public function validateAll(string $batchNo): bool
    {
        $records = $this->records($batchNo);

        if ($records->isEmpty()) {
            return false;
        }

        $lookup = $this->buildLookup();
        $records->each(fn (MoneyTransactionExcelBatch $record) => $this->validateRecord($record, $lookup));

        return true;
    }

    public function summaries(): Collection
    {
        return MoneyTransactionExcelBatch::ownedBy()
            ->selectRaw('
                batch_no,
                MAX(created_at) as created_at,
                COUNT(*) as total,
                SUM(CASE WHEN is_valid THEN 1 ELSE 0 END) as valid,
                SUM(CASE WHEN is_valid THEN 0 ELSE 1 END) as invalid
            ')
            ->groupBy('batch_no')
            ->orderBy('created_at', 'desc')
            ->get();
    }

    public function records(string $batchNo): Collection
    {
        return $this->query($batchNo)->orderBy('id')->get();
    }

    public function findRecord(string $batchNo, int|string $id): ?MoneyTransactionExcelBatch
    {
        return $this->query($batchNo)->find($id);
    }

    public function reviseRecord(MoneyTransactionExcelBatch $record, array $input): MoneyTransactionExcelBatch
    {
        $cents = Money::toCents($input['amount'] ?? null);

        $record->amount = $cents === null ? null : $cents / 100;
        $record->transaction_date = filled($input['transaction_date'] ?? null)
            ? Carbon::parse($input['transaction_date'])->setTimezone(config('app.timezone'))->format('Y-m-d')
            : null;
        $record->description = $input['description'] ?? null;
        $record->type = strtoupper($input['type']);
        $record->money_account_name = $input['money_account_name'] ?? null;
        $record->money_category_name = $input['money_category_name'] ?? null;
        $record->money_subcategory_name = ($input['money_subcategory_name'] ?? null) ?: null;

        $this->validateRecord($record, $this->buildLookup());

        return $record;
    }

    public function accept(string $batchNo): ?int
    {
        $records = $this->query($batchNo)->where('is_valid', true)->get();

        if ($records->isEmpty()) {
            return null;
        }

        return DB::transaction(function () use ($batchNo, $records) {
            $lookup = $this->buildLookup();
            $earliestDateByAccount = [];
            $importedCount = 0;

            foreach ($records as $record) {
                [$account, $category, $subCategory] = $this->resolve($record, $lookup);

                if (!$account || !$category) {
                    continue;
                }

                $transaction = new MoneyTransaction();
                $transaction->amount = Money::toCents($record->amount);
                $transaction->transaction_date = Carbon::parse($record->transaction_date)->startOfDay();
                $transaction->description = $record->description;
                $transaction->money_category_id = $category->id;
                $transaction->money_subcategory_id = $subCategory?->id;
                $transaction->money_account_id = $account->id;
                $transaction->type = $record->type;
                $transaction->user_id = $record->user_id;
                $transaction->save();

                $date = $transaction->getTransactionDateInYmd();
                $earliestDateByAccount[$account->id] = min($earliestDateByAccount[$account->id] ?? $date, $date);
                $importedCount++;
            }

            $this->query($batchNo)->delete();

            foreach ($earliestDateByAccount as $accountId => $date) {
                AccountBalance::recalculate($accountId, $date);
            }

            return $importedCount;
        });
    }

    public function reject(string $batchNo): bool
    {
        return (bool) $this->query($batchNo)->delete();
    }

    private function query(string $batchNo): Builder
    {
        return MoneyTransactionExcelBatch::ownedBy()->where('batch_no', $batchNo);
    }

    private function buildLookup(): array
    {
        return [
            'accounts'   => MoneyAccount::ownedBy()->get()->keyBy(fn ($account) => Str::lower(trim($account->name))),
            'categories' => MoneyCategory::ownedBy()->with('subCategory')->get()
                ->groupBy(fn ($category) => Str::lower(trim($category->name))),
        ];
    }

    private function resolve(MoneyTransactionExcelBatch $record, array $lookup): array
    {
        $account = $lookup['accounts']->get(Str::lower(trim((string) $record->money_account_name)));

        $category = $lookup['categories']
            ->get(Str::lower(trim((string) $record->money_category_name)), collect())
            ->first(fn ($category) => $category->type?->value === $record->type);

        $subCategory = null;
        if ($category && $record->money_subcategory_name) {
            $subCategory = $category->subCategory
                ->first(fn ($sub) => Str::lower(trim($sub->name)) === Str::lower(trim($record->money_subcategory_name)));
        }

        return [$account, $category, $subCategory];
    }

    private function validateRecord(MoneyTransactionExcelBatch $record, array $lookup): void
    {
        [$account, $category, $subCategory] = $this->resolve($record, $lookup);
        $errors = [];

        if (!$record->transaction_date) {
            $errors[] = __('Invalid date format.');
        }
        if (!$record->amount || (float) $record->amount <= 0) {
            $errors[] = __('Invalid amount.');
        }
        if (!in_array($record->type, array_column(FinanceTypeEnum::cases(), 'value'), true)) {
            $errors[] = __('Type must be INCOME or EXPENSE.');
        }
        if (!$account) {
            $errors[] = __("Account ':name' not found.", ['name' => $record->money_account_name]);
        }
        if (!$category) {
            $errors[] = __("Category ':name' not found for type :type.", [
                'name' => $record->money_category_name,
                'type' => $record->type,
            ]);
        }
        if ($category && $record->money_subcategory_name && !$subCategory) {
            $errors[] = __("Subcategory ':name' not found under ':category'.", [
                'name'     => $record->money_subcategory_name,
                'category' => $category->name,
            ]);
        }

        $record->is_valid = empty($errors);
        $record->error_message = empty($errors) ? null : implode(' ', $errors);
        $record->save();
    }
}
