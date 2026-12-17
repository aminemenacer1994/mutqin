<?php

namespace App\Models;

use App\Enums\TeacherHomeworkProgressStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherHomeworkProgressAssessment extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => TeacherHomeworkProgressStatus::class,
            'assessed_at' => 'datetime',
            'superseded_at' => 'datetime',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentRecipient::class, 'teacher_assignment_recipient_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(AiReciteAttempt::class, 'ai_recite_attempt_id');
    }
}