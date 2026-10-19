<?php

namespace HafizRuslan\WorkProject\app\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class MeetingNote extends Model
{
    use HasFactory;

    public const DISK = 'local';

    // summary_status values; null means no summary was requested (AI is not configured).
    public const SUMMARY_PENDING = 'pending';

    public const SUMMARY_DONE = 'done';

    public const SUMMARY_FAILED = 'failed';

    protected $table = 'wproject_meeting_notes';

    protected $fillable = [
        'project_id',
        'created_by',
        'title',
        'content',
        'ai_summary',
        'summary_status',
        'file_path',
    ];

    // The stored path is an internal detail; the raw text can be large, so it is only sent on request.
    protected $hidden = [
        'file_path',
    ];

    protected $appends = [
        'has_file',
    ];

    /**
     * Whether the original upload can be downloaded (only known when file_path was selected).
     */
    public function getHasFileAttribute(): bool
    {
        return !empty($this->attributes['file_path']);
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleteFile(): void
    {
        if ($this->file_path) {
            Storage::disk(self::DISK)->delete($this->file_path);
        }
    }

    protected static function booted()
    {
        static::deleted(fn (MeetingNote $note) => $note->deleteFile());
    }
}
