<?php

namespace HafizRuslan\Finance\app\Http\Controllers;

use App\Helpers\CacheTracker;
use App\Http\Controllers\Controller;
use HafizRuslan\Finance\app\Enums\FinanceCategoryEnum;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use HafizRuslan\Finance\app\Models\MoneyAccount;
use HafizRuslan\Finance\app\Models\MoneyCategory;
use HafizRuslan\Finance\app\Models\MoneySubCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class LookupController extends Controller
{
    private const TTL = 86400; // 24 hours

    public function clearCategoriesCache()
    {
        CacheTracker::clearTracked($this->trackerKey());
        Cache::forget(MoneyAccount::lookupCacheKey(Auth::id()));

        return response()->json(['message' => 'Done']);
    }

    public function getCategoriesEnum()
    {
        $categories = Cache::remember('categories_enum', self::TTL, fn () => array_map(fn ($category) => [
            'id'   => $category->value,
            'name' => $category->label(),
        ], FinanceCategoryEnum::cases()));

        return response()->json(['data' => $categories]);
    }

    public function getSubCategoriesEnum(Request $request)
    {
        $categoryName = $request->query('category');

        if ($categoryName) {
            $category = FinanceCategoryEnum::tryFrom($categoryName);

            if (!$category) {
                return response()->json(['error' => 'Invalid category'], 400);
            }

            return response()->json(['data' => $category->subcategories()]);
        }

        $all = Cache::remember('all_subcategories_enum', self::TTL, fn () => collect(FinanceCategoryEnum::cases())
            ->flatMap(fn ($category) => $category->subcategories())
            ->values()
            ->all());

        return response()->json(['data' => $all]);
    }

    public function getCategories(Request $request)
    {
        $type = $this->type($request);
        $userId = Auth::id();

        $categories = $this->rememberForUser("finance_categories_{$userId}_{$type}", fn () => MoneyCategory::ownedBy($userId)
            ->where('type', $type)
            ->orderBy('name')
            ->get(['id', 'name', 'description'])
            ->toArray());

        return response()->json(['data' => $categories]);
    }

    public function getSubCategories(Request $request)
    {
        $type = $this->type($request);
        $userId = Auth::id();
        $categoryId = $request->input('money_category_id');

        if ($categoryId) {
            $category = MoneyCategory::ownedBy($userId)->where('type', $type)->find($categoryId);

            if (!$category) {
                return response()->json(['error' => 'Invalid category'], 400);
            }
        }

        $cacheKey = $categoryId
            ? "finance_subcategories_{$userId}_{$categoryId}_{$type}"
            : "finance_subcategories_{$userId}_{$type}";

        $subCategories = $this->rememberForUser($cacheKey, fn () => MoneySubCategory::query()
            ->whereIn('money_category_id', MoneyCategory::ownedBy($userId)->where('type', $type)->select('id'))
            ->when($categoryId, fn ($query) => $query->where('money_category_id', $categoryId))
            ->orderBy('name')
            ->get(['id', 'name', 'description'])
            ->toArray());

        return response()->json(['data' => $subCategories]);
    }

    public function getFinanceTypeEnums()
    {
        $types = Cache::remember('finance_type_enums', self::TTL, fn () => array_map(fn ($type) => [
            'id'   => $type->value,
            'name' => $type->label(),
        ], FinanceTypeEnum::cases()));

        return response()->json(['data' => $types]);
    }

    public function getAccounts()
    {
        $userId = Auth::id();

        $accounts = Cache::remember(MoneyAccount::lookupCacheKey($userId), self::TTL, fn () => MoneyAccount::ownedBy($userId)
            ->orderBy('name')
            ->get(['id', 'name', 'description'])
            ->toArray());

        return response()->json(['data' => $accounts]);
    }

    private function type(Request $request): string
    {
        $type = FinanceTypeEnum::tryFrom((string) $request->input('type_income_expense'));

        return ($type ?? FinanceTypeEnum::EXPENSE)->value;
    }

    private function trackerKey(): string
    {
        return 'finance_keys_'.Auth::id();
    }

    /**
     * Cache a per-user lookup and register the key so it is cleared when categories change.
     */
    private function rememberForUser(string $key, \Closure $callback): array
    {
        CacheTracker::track($this->trackerKey(), $key);

        return Cache::remember($key, self::TTL, $callback);
    }
}
