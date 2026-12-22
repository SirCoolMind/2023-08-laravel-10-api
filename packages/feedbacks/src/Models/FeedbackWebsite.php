<?php

namespace HafizRuslan\Feedbacks\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class FeedbackWebsite extends Model
{
    use BelongsToUser;

    public const KEY_PREFIX = 'fbk_';

    public const DEFAULT_SETTINGS = [
        'title'           => 'Send us feedback',
        'greeting'        => 'Hi! Tell us what you think. We read every message.',
        'button_label'    => 'Feedback',
        'color'           => '#7367F0',
        'position'        => 'right',
        'require_email'   => false,
        'success_message' => 'Thank you! Your feedback has been sent.',
    ];

    protected $fillable = ['user_id', 'name', 'url', 'allowed_origins', 'settings', 'is_active'];

    protected function casts(): array
    {
        return [
            'allowed_origins' => 'array',
            'settings'        => 'array',
            'is_active'       => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $website) {
            $website->public_key ??= self::newPublicKey();
        });
    }

    public static function newPublicKey(): string
    {
        return self::KEY_PREFIX.Str::random(24);
    }

    public function feedbacks(): HasMany
    {
        return $this->hasMany(Feedback::class, 'website_id');
    }

    /** The code projects behind this system, in deploy order. */
    public function projects(): HasMany
    {
        return $this->hasMany(FeedbackProject::class, 'website_id')->orderBy('deploy_order')->orderBy('id');
    }

    public function scopeActiveKey(Builder $query, string $key): Builder
    {
        return $query->where('public_key', $key)->where('is_active', true);
    }

    public function widgetSettings(): array
    {
        return [...self::DEFAULT_SETTINGS, ...array_intersect_key($this->settings ?? [], self::DEFAULT_SETTINGS)];
    }

    public function allowsOrigin(?string $origin): bool
    {
        $allowed = array_filter($this->allowed_origins ?? []);

        if ($allowed === []) {
            return true;
        }

        if ($origin === null || $origin === '') {
            return false;
        }

        $origin = rtrim(strtolower($origin), '/');

        foreach ($allowed as $pattern) {
            $pattern = rtrim(strtolower(trim($pattern)), '/');

            if (!str_contains($pattern, '://')) {
                $host = parse_url($origin, PHP_URL_HOST);
                if ($host === $pattern || Str::is($pattern, $host)) {
                    return true;
                }

                continue;
            }

            if ($origin === $pattern || Str::is($pattern, $origin)) {
                return true;
            }
        }

        return false;
    }

    public function regenerateKey(): void
    {
        $this->forceFill(['public_key' => self::newPublicKey()])->save();
    }
}
