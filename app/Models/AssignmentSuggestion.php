<?php

namespace App\Models;

use App\Enums\AssignmentSuggestionIntent;
use App\Enums\AssignmentSuggestionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssignmentSuggestion extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => AssignmentSuggestionStatus::class,
            'intent' => AssignmentSuggestionIntent::class,
            'surah_number' => 'integer',
            'ayah_start' => 'integer',
            'ayah_end' => 'integer',
            'repetition_target' => 'integer',
            'suggested_due_on' => 'date',
            'evidence' => 'array',
            'dismissed_at' => 'datetime',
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
}
