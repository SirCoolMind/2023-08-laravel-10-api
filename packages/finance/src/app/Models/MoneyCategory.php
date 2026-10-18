<?php

namespace HafizRuslan\Finance\app\Models;

use App\Helpers\CacheTracker;
use App\Models\Concerns\BelongsToUser;
use HafizRuslan\Finance\app\Enums\FinanceTypeEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MoneyCategory extends Model
{
    use BelongsToUser;
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'type',
        'user_id',
    ];

    protected $casts = [
        'type' => FinanceTypeEnum::class,
    ];

    public function subCategory()
    {
        return $this->hasMany(MoneySubCategory::class, 'money_category_id', 'id');
    }

    public function clearUserCache(): void
    {
        CacheTracker::clearTracked("finance_keys_{$this->user_id}");
    }

    protected static function booted()
    {
        static::saved(fn (self $category) => $category->clearUserCache());
        static::deleted(fn (self $category) => $category->clearUserCache());
    }
}
