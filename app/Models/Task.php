<?php

namespace App\Models;

use App\Models\Concerns\BelongsToUser;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use BelongsToUser;
    use HasFactory;

    protected $fillable = ['name', 'is_completed', 'user_id'];

    protected $casts = [
        'is_completed' => 'boolean',
    ];
}
