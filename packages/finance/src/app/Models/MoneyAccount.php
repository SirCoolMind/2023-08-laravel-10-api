<?php

namespace HafizRuslan\Finance\app\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class MoneyAccount extends Model
{
    use BelongsToUser;
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'user_id',
    ];

    public function transactions()
    {
        return $this->hasMany(MoneyTransaction::class, 'money_account_id');
    }

    public function balances()
    {
        return $this->hasMany(MoneyBalance::class, 'money_account_id');
    }

    public static function lookupCacheKey(int|string|null $userId): string
    {
        return 'money_accounts_'.$userId;
    }

    public function clearUserCache(): void
    {
        Cache::forget(self::lookupCacheKey($this->user_id));
    }

    protected static function booted()
    {
        static::saved(fn (self $account) => $account->clearUserCache());
        static::deleted(fn (self $account) => $account->clearUserCache());
    }
}
