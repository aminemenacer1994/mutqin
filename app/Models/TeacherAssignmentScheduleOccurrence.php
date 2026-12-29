<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherAssignmentScheduleOccurrence extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'occurrence_on' => 'date',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentSchedule::class, 'teacher_assignment_schedule_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignment::class, 'teacher_assignment_id');
    }

    public function occurrenceDate(): string
    {
        return $this->occurrence_on?->toDateString() ?? '';
    }
}
