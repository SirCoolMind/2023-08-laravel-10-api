<?php

namespace HafizRuslan\Finance\Http\Controllers;

use App\Http\Controllers\Controller;
use HafizRuslan\Finance\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\Http\Resources\MoneyCategoryResource;
use HafizRuslan\Finance\Models\MoneyCategory;
use HafizRuslan\Finance\Models\MoneySubCategory;
use HafizRuslan\Finance\Models\MoneyTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        $record = $this->orNotFound(MoneyCategory::findOwned($id, ['subCategory']));

        return new MoneyCategoryResource($record);
    }

    public function store(Request $request)
    {
        return $this->save($request, new MoneyCategory(), __('Record successfully created.'));
    }

    public function update(Request $request, $id)
    {
        $record = $this->orNotFound(MoneyCategory::findOwned($id));

        return $this->save($request, $record, __('Record successfully updated.'));
    }

    public function destroy($id)
    {
        $record = $this->orNotFound(MoneyCategory::findOwned($id));

        if (MoneyTransaction::where('money_category_id', $record->id)->exists()) {
            return response()->json([
                'message' => __('This category is used by existing transactions and cannot be deleted.'),
            ], 422);
        }

        DB::transaction(function () use ($record) {
            $record->subCategory()->delete();
            $record->delete();
        });

        return $this->deleted();
    }

    private function save(Request $request, MoneyCategory $record, string $message)
    {
        $this->validateOrFail($request->all(), [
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

        $this->attemptOrFail(function () use ($request, $record) {
            DB::transaction(function () use ($request, $record) {
                $record->name = $request->input('name');
                $record->description = $request->input('description');
                $record->type = $request->input('type.id');
                $record->ensureOwner()->save();

                $this->syncSubCategories($request->input('sub_categories', []), $record);
            });
        });

        return $this->saved($message, new MoneyCategoryResource($record->load('subCategory')));
    }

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
