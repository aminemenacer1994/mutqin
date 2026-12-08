<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherBetaSetting extends Model
{
    protected $fillable = [
        'active',
        'max_teachers',
        'starts_at',
        'ends_at',
        'invite_ttl_hours',
        'ai_daily_limit',
        'real_student_imports',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'max_teachers' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'invite_ttl_hours' => 'integer',
            'ai_daily_limit' => 'integer',
            'real_student_imports' => 'boolean',
        ];
    }
}
