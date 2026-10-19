<?php

namespace HafizRuslan\Finance\app\Imports;

use App\Support\Money;
use HafizRuslan\Finance\app\Models\MoneyTransactionExcelBatch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Parse the template rows into staging records (money_transaction_excel_batches).
 * Validation against the user's accounts/categories happens afterwards in the controller.
 *
 * Template headings are slugged by Laravel Excel, e.g. "Date (YYYY-MM-DD)" => date_yyyy_mm_dd.
 */
class MoneyTransactionBatchImport implements ToCollection, WithHeadingRow
{
    public function __construct(
        protected string $batchNo,
        protected int|string|null $userId,
    ) {}

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $dateRaw = $row['date_yyyy_mm_dd'] ?? $row['date'] ?? null;
            $amountRaw = $row['amount'] ?? null;

            // Skip completely empty rows.
            if (blank($dateRaw) && blank($amountRaw)) {
                continue;
            }

            $cents = Money::toCents($amountRaw);

            MoneyTransactionExcelBatch::create([
                'batch_no'               => $this->batchNo,
                'user_id'                => $this->userId,
                'transaction_date'       => $this->parseDate($dateRaw),
                'amount'                 => $cents === null ? null : $cents / 100,
                'description'            => $this->text($row['description'] ?? null),
                'type'                   => strtoupper(trim((string) ($row['type_incomeexpense'] ?? $row['type'] ?? 'EXPENSE'))),
                'money_account_name'     => $this->text($row['account_name'] ?? null),
                'money_category_name'    => $this->text($row['category_name'] ?? null),
                'money_subcategory_name' => $this->text($row['subcategory_name_optional'] ?? $row['subcategory_name'] ?? null),
                'is_valid'               => false,
                'error_message'          => null,
            ]);
        }
    }

    private function parseDate(mixed $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            // Excel stores dates as serial numbers.
            return is_numeric($value)
                ? ExcelDate::excelToDateTimeObject($value)->format('Y-m-d')
                : Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        // Columns are VARCHAR(255); MySQL strict mode would reject longer text.
        return $value === '' ? null : mb_substr($value, 0, 255);
    }
}
