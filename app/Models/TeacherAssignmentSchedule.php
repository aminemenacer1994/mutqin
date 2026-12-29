<?php

namespace App\Models;

use App\Support\AssignmentRecurrence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherAssignmentSchedule extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'generate_from_on' => 'date',
            'next_due_on' => 'date',
            'paused_at' => 'datetime',
            'recording_required' => 'boolean',
            'surah_number' => 'integer',
            'ayah_start' => 'integer',
            'ayah_end' => 'integer',
            'repetition_target' => 'integer',
            'session_settings' => 'array',
            'instruction_audio_asset_id' => 'integer',
            'recitation_demo_audio_asset_id' => 'integer',
            'source_ai_recite_attempt_id' => 'integer',
        ];
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(TeacherAssignmentScheduleStudent::class);
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(TeacherAssignmentScheduleOccurrence::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class);
    }

    public function isActive(): bool
    {
        return $this->status === AssignmentRecurrence::STATUS_ACTIVE;
    }

    public function startsOnDate(): string
    {
        return $this->starts_on?->toDateString() ?? '';
    }

    public function endsOnDate(): ?string
    {
        return $this->ends_on?->toDateString();
    }

    public function generateFromDate(): string
    {
        return $this->generate_from_on?->toDateString() ?? $this->startsOnDate();
    }

    public function nextDueDate(): ?string
    {
        return $this->next_due_on?->toDateString();
    }

    /**
     * @return list<int>
     */
    public function weekdayList(): array
    {
        return AssignmentRecurrence::normaliseWeekdays(is_array($this->weekdays) ? $this->weekdays : []);
    }
}
