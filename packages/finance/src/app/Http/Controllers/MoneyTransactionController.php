<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Rules\MoneyAmount;
use App\Support\Money;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Http\Resources\MoneyTransactionResource;
use HafizRuslan\Finance\app\Jobs\ProcessAccountBalance;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use SirCoolMind\UploadedFiles\app\Models\UploadedFile;

class MoneyTransactionController extends Controller
{
    public function index()
    {
        $sortBy = match (request()->input('sort_by.0.key')) {
            'date'   => 'transaction_date',
            'amount' => 'amount',
            default  => 'id',
        };

        $search = request()->input('filter.search');
        $startDate = request()->input('filter.start_date');
        $endDate = request()->input('filter.end_date');

        $records = MoneyTransaction::ownedBy()
            ->with($this->withRelations())
            ->when($search, fn ($query) => $query->where('description', 'like', "%{$search}%"))
            ->when($startDate, fn ($query) => $query->where('transaction_date', '>=', Carbon::parse($startDate)->startOfDay()))
            ->when($endDate, fn ($query) => $query->where('transaction_date', '<=', Carbon::parse($endDate)->endOfDay()))
            ->orderBy($sortBy, $this->sortDirection())
            ->paginate($this->perPage());

        return MoneyTransactionResource::collection($records);
    }

    public function show($id)
    {
        $record = MoneyTransaction::ownedBy()->with($this->withRelations())->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new MoneyTransactionResource($record);
    }

    public function store(Request $request)
    {
        $validator = $this->getValidator($request);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record = DB::transaction(fn () => $this->setRecord($request, new MoneyTransaction()));
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => __('Record successfully created.'),
            'data'    => new MoneyTransactionResource($record->load($this->withRelations())),
        ]);
    }

    public function update(Request $request, $id)
    {
        $record = MoneyTransaction::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        if ($record->money_transfer_id) {
            return response()->json([
                'message' => __('This transaction belongs to a transfer. Edit the transfer instead.'),
                'errors'  => __('This transaction belongs to a transfer. Edit the transfer instead.'),
            ], 422);
        }

        $validator = $this->getValidator($request);
        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record = DB::transaction(fn () => $this->setRecord($request, $record));
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => __('Record successfully updated.'),
            'data'    => new MoneyTransactionResource($record->load($this->withRelations())),
        ]);
    }

    public function destroy($id)
    {
        $record = MoneyTransaction::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        if ($record->money_transfer_id) {
            return response()->json([
                'message' => __('This transaction belongs to a transfer. Delete the transfer instead.'),
            ], 422);
        }

        $accountId = $record->money_account_id;
        $date = $record->getTransactionDateInYmd();

        $record->delete();

        if ($accountId) {
            ProcessAccountBalance::dispatch($accountId, $date);
        }

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function setRecord(Request $request, MoneyTransaction $record): MoneyTransaction
    {
        $originalAccountId = $record->getOriginal('money_account_id');
        $originalDate = $record->exists ? $record->getTransactionDateInYmd() : null;

        $record->amount = Money::toCents($request->input('amount'));
        $record->transaction_date = Carbon::parse($request->input('transaction_date'))->setTimezone(config('app.timezone'));
        $record->description = $request->input('description');
        $record->money_category_id = $request->input('money_category.id');
        $record->money_subcategory_id = $request->input('money_subcategory.id');
        $record->money_account_id = $request->input('money_account.id');
        $record->type = $request->input('type.id');
        $record->user_id ??= Auth::id();
        $record->save();

        UploadedFile::syncFiles($record->transactionImages, $request->input('transaction_images'));

        if ($request->hasFile('transaction_images_upload')) {
            UploadedFile::store($record, MoneyTransaction::FileTypeTransactionImages, $request->file('transaction_images_upload'));
        }

        // Recalculate balances from the earliest affected date, for both old and new account.
        $accountIds = array_unique(array_filter([$originalAccountId, $record->money_account_id]));
        $fromDate = collect([$originalDate, $record->getTransactionDateInYmd()])->filter()->min();

        DB::afterCommit(function () use ($accountIds, $fromDate) {
            foreach ($accountIds as $accountId) {
                ProcessAccountBalance::dispatch($accountId, $fromDate);
            }
        });

        return $record;
    }

    private function withRelations(): array
    {
        return ['moneyCategory', 'moneySubCategory', 'moneyAccount', 'transactionImages'];
    }

    private function getValidator(Request $request)
    {
        $userId = Auth::id();

        return Validator::make($request->all(), [
            'amount'            => ['required', new MoneyAmount()],
            'transaction_date'  => ['required', 'date', 'after_or_equal:1970-01-02', 'before:2038-01-01'],
            'description'       => ['nullable', 'string', 'max:255'],
            'type.id'           => ['required', new Enum(FinanceTypeEnum::class)],
            'money_account.id'  => ['required', Rule::exists('money_accounts', 'id')->where('user_id', $userId)],
            'money_category.id' => [
                'required',
                Rule::exists('money_categories', 'id')
                    ->where('user_id', $userId)
                    ->where('type', $request->input('type.id')),
            ],
            'money_subcategory.id' => [
                'nullable',
                Rule::exists('money_subcategories', 'id')
                    ->where('user_id', $userId)
                    ->where('money_category_id', $request->input('money_category.id')),
            ],
            // The SPA uploads a single file, other clients may send an array.
            ...(is_array($request->file('transaction_images_upload'))
                ? ['transaction_images_upload.*' => ['image', 'max:5120']]
                : ['transaction_images_upload' => ['nullable', 'image', 'max:5120']]),
        ], [], [
            'type.id'              => 'type',
            'money_account.id'     => 'account',
            'money_category.id'    => 'category',
            'money_subcategory.id' => 'sub category',
        ]);
    }
}
