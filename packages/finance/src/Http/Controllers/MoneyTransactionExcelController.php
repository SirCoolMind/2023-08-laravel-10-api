<?php

namespace HafizRuslan\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Finance\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\Exports\MoneyTransactionTemplateExport;
use HafizRuslan\Finance\Services\TransactionImportBatches;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class MoneyTransactionExcelController extends Controller
{
    public function __construct(private readonly TransactionImportBatches $batches) {}

    public function downloadTemplate()
    {
        return Excel::download(new MoneyTransactionTemplateExport(), 'transaction_import_template.xlsx');
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ]);

        $batchNo = $this->attemptOrFail(fn () => $this->batches->import($request->file('file')), __('Error importing file.'));

        if (!$this->batches->validateAll($batchNo)) {
            return response()->json(['message' => __('The file does not contain any transaction rows.')], 422);
        }

        return response()->json([
            'message'  => __('File uploaded and parsed successfully.'),
            'batch_no' => $batchNo,
        ]);
    }

    public function listBatches()
    {
        return response()->json(['data' => $this->batches->summaries()]);
    }

    public function preview($batchNo)
    {
        $records = $this->batches->records($batchNo);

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
        $importedCount = $this->attemptOrFail(fn () => $this->batches->accept($batchNo), __('Import failed.'));

        if ($importedCount === null) {
            return response()->json(['message' => __('No valid records to import.')], 400);
        }

        return response()->json([
            'message'        => __('Successfully imported :count transactions.', ['count' => $importedCount]),
            'imported_count' => $importedCount,
        ]);
    }

    public function reject($batchNo)
    {
        if (!$this->batches->reject($batchNo)) {
            return $this->notFound(__('Batch not found.'));
        }

        return response()->json(['message' => __('Batch rejected successfully.')]);
    }

    public function updateRecord(Request $request, $batchNo, $id)
    {
        $record = $this->orNotFound($this->batches->findRecord($batchNo, $id));

        $this->validateOrFail($request->all(), [
            'transaction_date'       => ['nullable', 'date', 'after_or_equal:1970-01-02', 'before:2038-01-01'],
            'type'                   => ['required', Rule::in(array_column(FinanceTypeEnum::cases(), 'value'))],
            'description'            => ['nullable', 'string', 'max:255'],
            'money_account_name'     => ['nullable', 'string', 'max:255'],
            'money_category_name'    => ['nullable', 'string', 'max:255'],
            'money_subcategory_name' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json([
            'message' => __('Record updated and revalidated.'),
            'data'    => $this->batches->reviseRecord($record, $request->all()),
        ]);
    }
}
