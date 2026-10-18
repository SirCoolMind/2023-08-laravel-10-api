<?php

namespace HafizRuslan\WorkProject\app\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class MeetingNote extends Model
{
    use HasFactory;

    protected $table = 'wproject_meeting_notes';

    protected $fillable = [
        'project_id',
        'created_by',
        'title',
        'content',
        'ai_summary',
        'file_path',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
