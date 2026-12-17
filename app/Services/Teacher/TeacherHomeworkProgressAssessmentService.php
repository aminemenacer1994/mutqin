<?php

namespace App\Services\Teacher;

use App\Enums\TeacherHomeworkProgressStatus;
use App\Models\AiReciteAttempt;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherHomeworkProgressAssessment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TeacherHomeworkProgressAssessmentService
{
    public const REVIEW_KIND_APPROVED = 'approved';
    public const REVIEW_KIND_CORRECTION = 'correction';
    public const REVIEW_KIND_PLAYBACK_REVIEWED = 'playback_reviewed';

    /**
     * Optional teacher judgement on student learning progress during homework review.
     * Omitted status must not create or overwrite a prior valid assessment.
     */
    public function recordOnReview(
        User $teacher,
        TeacherAssignmentRecipient $recipient,
        string $reviewKind,
        Carbon $assessedAt,
        ?string $status,
        ?AiReciteAttempt $attempt = null,
    ): ?TeacherHomeworkProgressAssessment {
        $normalized = $status !== null ? trim($status) : '';
        if ($normalized === '') {
            return null;
        }

        $enum = TeacherHomeworkProgressStatus::tryFrom($normalized);
        if ($enum === null) {
            throw ValidationException::withMessages([
                'student_progress' => 'Choose improving, consistent, or needs support.',
            ]);
        }

        $assignment = $recipient->assignment;
        $category = (string) ($assignment?->hifz_category ?? 'sabaq');

        $active = TeacherHomeworkProgressAssessment::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->whereNull('superseded_at')
            ->orderByDesc('id')
            ->first();
        if ($active instanceof TeacherHomeworkProgressAssessment
            && ($active->status instanceof TeacherHomeworkProgressStatus
                ? $active->status->value
                : (string) $active->status) === $enum->value) {
            return $active;
        }

        if ($active instanceof TeacherHomeworkProgressAssessment) {
            $active->forceFill(['superseded_at' => $assessedAt])->save();
        }

        $row = new TeacherHomeworkProgressAssessment;
        $row->forceFill([
            'teacher_id' => (int) $teacher->id,
            'student_id' => (int) $recipient->student_id,
            'teacher_assignment_recipient_id' => (int) $recipient->id,
            'ai_recite_attempt_id' => $attempt?->id,
            'category' => mb_substr($category, 0, 24),
            'status' => $enum->value,
            'review_kind' => mb_substr($reviewKind, 0, 24),
            'assessed_at' => $assessedAt,
        ])->save();

        return $row->fresh() ?? $row;
    }

    public function supersedeActiveForRecipient(TeacherAssignmentRecipient $recipient, ?Carbon $at = null): void
    {
        $when = $at ?? now();
        TeacherHomeworkProgressAssessment::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->whereNull('superseded_at')
            ->update(['superseded_at' => $when]);
    }

    /**
     * Active judgement, plus the latest superseded one when nothing is active.
     * The previous value is context only and must not be treated as a selection.
     *
     * @return array{current: array<string, mixed>|null, previous: array<string, mixed>|null}
     */
    public function presentForRecipient(TeacherAssignmentRecipient $recipient): array
    {
        $row = TeacherHomeworkProgressAssessment::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->orderByDesc('assessed_at')
            ->orderByDesc('id')
            ->first();

        if (! $row instanceof TeacherHomeworkProgressAssessment) {
            return ['current' => null, 'previous' => null];
        }

        $presented = $this->presentRow($row);
        if ($row->superseded_at !== null) {
            return ['current' => null, 'previous' => $presented];
        }

        return ['current' => $presented, 'previous' => null];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function presentActive(TeacherAssignmentRecipient $recipient): ?array
    {
        return $this->presentForRecipient($recipient)['current'];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRow(TeacherHomeworkProgressAssessment $row): array
    {
        return [
            'status' => $row->status instanceof TeacherHomeworkProgressStatus
                ? $row->status->value
                : (string) $row->status,
            'category' => (string) $row->category,
            'assessed_at' => $row->assessed_at?->toIso8601String(),
            'review_kind' => (string) $row->review_kind,
        ];
    }
}