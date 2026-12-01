<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentGuardianFeedbackAcknowledgement extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'acknowledged_at' => 'datetime',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'parent_user_id');
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(TeacherNote::class, 'teacher_note_id');
    }
}