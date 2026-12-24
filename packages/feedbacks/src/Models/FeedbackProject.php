<?php

namespace HafizRuslan\Feedbacks\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedbackProject extends Model
{
    public const TYPES = ['backend', 'frontend', 'mobile', 'other'];

    /** Default deploy order per type: the API first, the app that depends on it later. */
    public const DEPLOY_ORDER = ['backend' => 10, 'other' => 20, 'frontend' => 30, 'mobile' => 40];

    /** One folder name inside the owner's projects folder: no slashes, no leading dot. */
    public const FOLDER_RULE = 'regex:/\A[A-Za-z0-9_][A-Za-z0-9._ -]*\z/';

    /** A relative path below it, each part following the same rule. */
    public const SUBFOLDER_RULE = 'regex:/\A[A-Za-z0-9_][A-Za-z0-9._ -]*(\/[A-Za-z0-9_][A-Za-z0-9._ -]*)*\z/';

    protected $fillable = ['website_id', 'name', 'type', 'folder', 'subfolder', 'repository', 'local_path', 'stack', 'deploy_order'];

    protected $attributes = ['subfolder' => ''];

    protected function casts(): array
    {
        return ['deploy_order' => 'integer'];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(FeedbackWebsite::class, 'website_id');
    }
}
