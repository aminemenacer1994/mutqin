<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TeacherBetaGroup extends Model
{
    protected $fillable = [
        'name',
        'sort_order',
        'participant_limit',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'participant_limit' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
