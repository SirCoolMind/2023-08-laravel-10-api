<?php

namespace HafizRuslan\WorkProject\app\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    protected $table = 'wproject_projects';

    protected $fillable = [
        'name',
        'description',
        'company',
    ];

    public function members()
    {
        return $this->hasMany(ProjectMember::class, 'project_id');
    }

    public function notes()
    {
        return $this->hasMany(MeetingNote::class, 'project_id');
    }
}
