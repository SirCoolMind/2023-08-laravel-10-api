<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Rules\MoneyAmount;
use App\Support\Money;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Http\Resources\MoneyTransferResource;
use HafizRuslan\Finance\app\Jobs\ProcessAccountBalance;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use HafizRuslan\Finance\app\Models\MoneyTransfer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MoneyTransferController extends Controller
{
    public function index()
    {
        $sortBy = match (request()->input('sort_by.0.key')) {
            'date'   => 'transaction_date',
            'amount' => 'amount',
            default  => 'id',
        };

        $startDate = request()->input('filter.start_date');
        $endDate = request()->input('filter.end_date');

        $records = MoneyTransfer::ownedBy()
            ->with($this->withRelations())
            ->when($startDate, fn ($query) => $query->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay()))
            ->when($endDate, fn ($query) => $query->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay()))
            ->orderBy($sortBy, $this->sortDirection())
            ->paginate($this->perPage());

        return MoneyTransferResource::collection($records);
    }

    public function show($id)
    {
        $record = MoneyTransfer::ownedBy()->with($this->withRelations())->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new MoneyTransferResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new MoneyTransfer(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = MoneyTransfer::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = MoneyTransfer::ownedBy()->with(['sourceTransaction', 'targetTransaction'])->find($id);

        if (!$record) {
            return $this->notFound();
        }

        try {
            DB::transaction(function () use ($record) {
                $accountIds = array_unique(array_filter([$record->source_account_id, $record->target_account_id]));
                $date = $record->getTransactionDateInYmd();

                $record->sourceTransaction?->delete();
                $record->targetTransaction?->delete();
                $record->delete();

                $this->recalculateAfterCommit($accountIds, $date);
            });
        } catch (\Throwable $th) {
            return $this->serverError($th, __('Error deleting record.'));
        }

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, MoneyTransfer $record, string $message)
    {
        $validator = $this->getValidator($request);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record = DB::transaction(function () use ($request, $record) {
                $previousAccountIds = [$record->getOriginal('source_account_id'), $record->getOriginal('target_account_id')];
                $previousDate = $record->exists ? $record->getTransactionDateInYmd() : null;

                $record = $this->setRecord($request, $record);
                $this->setTransactionItems($record);

                $accountIds = array_unique(array_filter([
                    ...$previousAccountIds,
                    $record->source_account_id,
                    $record->target_account_id,
                ]));
                $fromDate = collect([$previousDate, $record->getTransactionDateInYmd()])->filter()->min();
                $this->recalculateAfterCommit($accountIds, $fromDate);

                return $record;
            });
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new MoneyTransferResource($record->load($this->withRelations())),
        ]);
    }

    private function setRecord(Request $request, MoneyTransfer $record): MoneyTransfer
    {
        $record->source_account_id = $request->input('source_account.id');
        $record->target_account_id = $request->input('target_account.id');
        $record->amount = Money::toCents($request->input('amount'));
        $record->transaction_date = Carbon::parse($request->input('transaction_date'))->setTimezone(config('app.timezone'));
        $record->description = $request->input('description');
        $record->user_id ??= Auth::id();
        $record->save();

        return $record;
    }

    /**
     * A transfer is mirrored as an EXPENSE on the source account and an INCOME on the target account.
     */
    private function setTransactionItems(MoneyTransfer $record): void
    {
        $legs = [
            [FinanceTypeEnum::EXPENSE, $record->sourceTransaction()->first(), $record->source_account_id],
            [FinanceTypeEnum::INCOME, $record->targetTransaction()->first(), $record->target_account_id],
        ];

        foreach ($legs as [$type, $transaction, $accountId]) {
            $transaction ??= new MoneyTransaction();
            $transaction->money_category_id = $this->transferCategory($type, $record->user_id)->id;
            $transaction->money_subcategory_id = null;
            $transaction->type = $type;
            $transaction->money_transfer_id = $record->id;
            $transaction->money_account_id = $accountId;
            $transaction->amount = $record->amount;
            // The model accessor returns a UTC ISO string; copy the stored local time instead.
            $transaction->transaction_date = $record->getAttributes()['transaction_date'];
            $transaction->description = $record->description;
            $transaction->user_id = $record->user_id;
            $transaction->save();
        }
    }

    private function recalculateAfterCommit(array $accountIds, ?string $fromDate): void
    {
        DB::afterCommit(function () use ($accountIds, $fromDate) {
            foreach ($accountIds as $accountId) {
                ProcessAccountBalance::dispatch($accountId, $fromDate);
            }
        });
    }

    private function transferCategory(FinanceTypeEnum $type, int|string $userId): MoneyCategory
    {
        return MoneyCategory::firstOrCreate(
            ['user_id' => $userId, 'name' => 'Transfer', 'type' => $type],
            ['description' => 'Utilized for transfer module'],
        );
    }

    private function withRelations(): array
    {
        return [
            'sourceTransaction.moneyCategory',
            'sourceTransaction.moneySubCategory',
            'sourceTransaction.moneyAccount',
            'sourceTransaction.transactionImages',
            'targetTransaction.moneyCategory',
            'targetTransaction.moneySubCategory',
            'targetTransaction.moneyAccount',
            'targetTransaction.transactionImages',
            'sourceMoneyAccount',
            'targetMoneyAccount',
            'transactionImages',
        ];
    }

    private function getValidator(Request $request)
    {
        $ownedAccount = Rule::exists('money_accounts', 'id')->where('user_id', Auth::id());

        return Validator::make($request->all(), [
            'amount'            => ['required', new MoneyAmount()],
            'transaction_date'  => ['required', 'date', 'after_or_equal:1970-01-02', 'before:2038-01-01'],
            'description'       => ['nullable', 'string', 'max:255'],
            'source_account.id' => ['required', $ownedAccount],
            'target_account.id' => ['required', $ownedAccount, 'different:source_account.id'],
        ], [
            'target_account.id.different' => __('The target account must be different from the source account.'),
        ], [
            'source_account.id' => 'source account',
            'target_account.id' => 'target account',
        ]);
    }
}
