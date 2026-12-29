<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeacherAssignmentScheduleStudent extends Model
{
    protected $guarded = ['*'];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentSchedule::class, 'teacher_assignment_schedule_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
