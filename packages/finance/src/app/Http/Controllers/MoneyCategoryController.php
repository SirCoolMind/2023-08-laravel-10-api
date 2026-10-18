<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Http\Resources\MoneyCategoryResource;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneySubCategory;
use HafizRuslan\Finance\app\Models\MoneyTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class MoneyCategoryController extends Controller
{
    public function index()
    {
        $search = request()->input('q') ?? request()->input('filter.search');
        $type = request()->input('filter.type');

        $records = MoneyCategory::ownedBy()
            ->with('subCategory')
            ->when($search, fn ($query) => $query->where('name', 'like', "%{$search}%"))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->orderBy('name', $this->sortDirection())
            ->paginate($this->perPage());

        return MoneyCategoryResource::collection($records);
    }

    public function show($id)
    {
        $record = MoneyCategory::ownedBy()->with('subCategory')->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return new MoneyCategoryResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new MoneyCategory(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = MoneyCategory::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = MoneyCategory::ownedBy()->find($id);

        if (!$record) {
            return $this->notFound();
        }

        if (MoneyTransaction::where('money_category_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This category is used by existing transactions and cannot be deleted.'),
            ], 422);
        }

        DB::transaction(function () use ($record) {
            $record->subCategory()->delete();
            $record->delete();
        });

        return response()->json(['message' => __('Record successfully deleted.')]);
    }

    private function save(Request $request, MoneyCategory $record, string $message)
    {
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('money_categories', 'name')
                    ->where('user_id', Auth::id())
                    ->where('type', $request->input('type.id'))
                    ->ignore($record->id),
            ],
            'description'                  => ['nullable', 'string', 'max:255'],
            'type.id'                      => ['required', new Enum(FinanceTypeEnum::class)],
            'sub_categories'               => ['array'],
            'sub_categories.*.name'        => ['required', 'string', 'max:255', 'distinct'],
            'sub_categories.*.description' => ['nullable', 'string', 'max:255'],
        ], [], [
            'type.id'               => 'type',
            'sub_categories.*.name' => 'sub category name',
        ]);

        if ($validator->fails()) {
            return $this->validationFailed($validator);
        }

        try {
            $record = DB::transaction(function () use ($request, $record) {
                $record->name = $request->input('name');
                $record->description = $request->input('description');
                $record->type = $request->input('type.id');
                $record->user_id ??= Auth::id();
                $record->save();

                $this->syncSubCategories($request->input('sub_categories', []), $record);

                return $record;
            });
        } catch (\Throwable $th) {
            return $this->serverError($th);
        }

        return response()->json([
            'message' => $message,
            'data'    => new MoneyCategoryResource($record->load('subCategory')),
        ]);
    }

    /**
     * Create, update and delete sub categories so they match the incoming list.
     */
    private function syncSubCategories(array $incoming, MoneyCategory $record): void
    {
        $existing = $record->subCategory()->get()->keyBy('id');
        $keptIds = [];

        foreach ($incoming as $item) {
            $subCategory = $existing->get(data_get($item, 'id')) ?? new MoneySubCategory();

            $subCategory->money_category_id = $record->id;
            $subCategory->name = data_get($item, 'name');
            $subCategory->description = data_get($item, 'description');
            $subCategory->user_id = $record->user_id;
            $subCategory->save();

            $keptIds[] = $subCategory->id;
        }

        $record->subCategory()->whereNotIn('id', $keptIds)->delete();

        // Saving the category already cleared the lookup cache, but sub categories changed after that.
        $record->clearUserCache();
    }
}
