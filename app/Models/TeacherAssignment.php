<?php

namespace App\Models;

use App\Enums\AssignmentKind;
use Database\Factories\TeacherAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TeacherAssignment extends Model
{
    /** @use HasFactory<TeacherAssignmentFactory> */
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'kind' => AssignmentKind::class,
            'hifz_category' => 'string',
            'activity' => 'string',
            'recording_required' => 'boolean',
            'surah_number' => 'integer',
            'ayah_start' => 'integer',
            'ayah_end' => 'integer',
            'repetition_target' => 'integer',
            'due_at' => 'datetime',
            'priority' => 'string',
            'source_ai_recite_attempt_id' => 'integer',
            'session_settings' => 'array',
            'occurrence_on' => 'date',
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

    public function learningGroup(): BelongsTo
    {
        return $this->belongsTo(LearningGroup::class);
    }

    public function learningPlan(): BelongsTo
    {
        return $this->belongsTo(LearningPlan::class);
    }

    public function learningPlanItem(): BelongsTo
    {
        return $this->belongsTo(LearningPlanItem::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentSchedule::class, 'teacher_assignment_schedule_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(TeacherAssignmentRecipient::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(TeacherNote::class, 'teacher_assignment_id');
    }

    public function instructionAudioAsset(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentAudioAsset::class, 'instruction_audio_asset_id');
    }

    public function recitationDemoAudioAsset(): BelongsTo
    {
        return $this->belongsTo(TeacherAssignmentAudioAsset::class, 'recitation_demo_audio_asset_id');
    }

    public function instructionAudioRevisions(): HasMany
    {
        return $this->hasMany(TeacherAssignmentAudioRevision::class);
    }
}
