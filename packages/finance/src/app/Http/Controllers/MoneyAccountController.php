<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Finance\app\Http\Resources\MoneyAccountResource;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MoneyAccountController extends Controller
{
    public function index()
    {
        $search = request()->input('q') ?? request()->input('filter.search');

        $records = MoneyAccount::ownedBy()
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name', $this->sortDirection())
            ->paginate($this->perPage());

        return MoneyAccountResource::collection($records);
    }

    public function show($id)
    {
        $record = MoneyAccount::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new MoneyAccountResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new MoneyAccount(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = MoneyAccount::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = MoneyAccount::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        if ($record->transactions()->exists()) {
            return response()->json([
                'message' => __('This account still has transactions. Remove or move them first.'),
            ], 422);
        }

        DB::transaction(function () use ($record) {
            $record->balances()->delete();
            $record->delete();
        });

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, MoneyAccount $record, string $message)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('money_accounts', 'name')->where('user_id', Auth::id())->ignore($record->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record->name = $request->input('name');
            $record->description = $request->input('description');
            $record->user_id ??= Auth::id();
            $record->save();
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new MoneyAccountResource($record),
        ]);
    }
}
