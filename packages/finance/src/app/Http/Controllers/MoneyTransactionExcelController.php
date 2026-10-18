<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Support\Money;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Exports\MoneyTransactionTemplateExport;
use HafizRuslan\Finance\app\Imports\MoneyTransactionBatchImport;
use HafizRuslan\Finance\app\Jobs\ProcessAccountBalance;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use HafizRuslan\Finance\app\Models\MoneyTransactionExcelBatch;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Excel import flow: upload -> staging rows (batch) -> review/fix -> accept or reject.
 */
class MoneyTransactionExcelController extends Controller
{
    public function downloadTemplate()
    {
        return Excel::download(new MoneyTransactionTemplateExport(), 'transaction_import_template.xlsx');
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $batchNo = (string) Str::uuid();

        try {
            Excel::import(new MoneyTransactionBatchImport($batchNo, Auth::id()), $request->file('file'));
        } catch (\Throwable $e) {
            return $this->serverError($e, __('Error importing file.'));
        }

        $records = $this->batchQuery($batchNo)->get();

        if ($records->isEmpty()) {
            return response()->json(['message' => __('The file does not contain any transaction rows.')], 422);
        }

        $lookup = $this->buildLookup();
        $records->each(fn (MoneyTransactionExcelBatch $record) => $this->validateRecord($record, $lookup));

        return response()->json([
            'message'  => __('File uploaded and parsed successfully.'),
            'batch_no' => $batchNo,
        ]);
    }

    public function listBatches()
    {
        $batches = MoneyTransactionExcelBatch::ownedBy()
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

        return response()->json(['data' => $batches]);
    }

    public function preview($batchNo)
    {
        $records = $this->batchQuery($batchNo)->orderBy('id')->get();

        if ($records->isEmpty()) {
            return $this->notFound(__('Batch not found.'));
        }

        return response()->json([
            'data'    => $records,
            'summary' => [
                'total'   => $records->count(),
                'valid'   => $records->where('is_valid', true)->count(),
                'invalid' => $records->where('is_valid', false)->count(),
            ],
        ]);
    }

    public function accept($batchNo)
    {
        $records = $this->batchQuery($batchNo)->where('is_valid', true)->get();

        if ($records->isEmpty()) {
            return response()->json(['message' => __('No valid records to import.')], 400);
        }

        try {
            $importedCount = DB::transaction(function () use ($batchNo, $records) {
                $lookup = $this->buildLookup();
                $earliestDateByAccount = [];
                $importedCount = 0;

                foreach ($records as $record) {
                    [$account, $category, $subCategory] = $this->resolve($record, $lookup);

                    // Data may have changed since validation, so skip rows that no longer resolve.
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

                $this->batchQuery($batchNo)->delete();

                // One recalculation per account, from its earliest imported date.
                DB::afterCommit(function () use ($earliestDateByAccount) {
                    foreach ($earliestDateByAccount as $accountId => $date) {
                        ProcessAccountBalance::dispatch($accountId, $date);
                    }
                });

                return $importedCount;
            });
        } catch (\Throwable $e) {
            return $this->serverError($e, __('Import failed.'));
        }

        return response()->json([
            'message'        => __('Successfully imported :count transactions.', ['count' => $importedCount]),
            'imported_count' => $importedCount,
        ]);
    }

    public function reject($batchNo)
    {
        $deleted = $this->batchQuery($batchNo)->delete();

        if (!$deleted) {
            return $this->notFound(__('Batch not found.'));
        }

        return response()->json(['message' => __('Batch rejected successfully.')]);
    }

    public function updateRecord(Request $request, $batchNo, $id)
    {
        $record = $this->batchQuery($batchNo)->find($id);

        if (!$record) {
            return $this->notFound();
        }

        $validator = \Validator::make($request->all(), [
            'transaction_date'       => ['nullable', 'date', 'after_or_equal:1970-01-02', 'before:2038-01-01'],
            'type'                   => ['required', Rule::in(array_column(FinanceTypeEnum::cases(), 'value'))],
            'description'            => ['nullable', 'string', 'max:255'],
            'money_account_name'     => ['nullable', 'string', 'max:255'],
            'money_category_name'    => ['nullable', 'string', 'max:255'],
            'money_subcategory_name' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        $cents = Money::toCents($request->input('amount'));

        $record->amount = $cents === null ? null : $cents / 100;
        $record->transaction_date = $request->filled('transaction_date')
            ? Carbon::parse($request->input('transaction_date'))->setTimezone(config('app.timezone'))->format('Y-m-d')
            : null;
        $record->description = $request->input('description');
        $record->type = strtoupper($request->input('type'));
        $record->money_account_name = $request->input('money_account_name');
        $record->money_category_name = $request->input('money_category_name');
        $record->money_subcategory_name = $request->input('money_subcategory_name') ?: null;

        $this->validateRecord($record, $this->buildLookup());

        return response()->json([
            'message' => __('Record updated and revalidated.'),
            'data'    => $record,
        ]);
    }

    private function batchQuery(string $batchNo)
    {
        return MoneyTransactionExcelBatch::ownedBy()->where('batch_no', $batchNo);
    }

    /**
     * The current user's accounts and categories keyed by lower-cased name,
     * so the Excel names match case-insensitively.
     *
     * @return array{accounts: Collection, categories: Collection}
     */
    private function buildLookup(): array
    {
        return [
            'accounts'   => MoneyAccount::ownedBy()->get()->keyBy(fn ($account) => Str::lower(trim($account->name))),
            'categories' => MoneyCategory::ownedBy()->with('subCategory')->get()
                ->groupBy(fn ($category) => Str::lower(trim($category->name))),
        ];
    }

    /**
     * Find the account, category (matching the row type) and sub category for a staging row.
     */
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
