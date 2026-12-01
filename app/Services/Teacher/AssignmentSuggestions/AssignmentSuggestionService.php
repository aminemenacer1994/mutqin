<?php

namespace App\Services\Teacher\AssignmentSuggestions;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\AssignmentSuggestionIntent;
use App\Enums\AssignmentSuggestionStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\AssignmentSuggestion;
use App\Models\GroupMembership;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\MemorisationWeakSpot;
use App\Models\StudentSelfAssessment;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherLesson;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Support\AssignmentSuggestionSettings;
use App\Support\QuranMetadata;
use App\Support\SmartRevisionSettings;
use App\Support\TeacherFeatures;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Stores optional next-assignment suggestions after a teacher approves homework.
 *
 * Reading and dismissing suggestions never creates, publishes, or assigns work.
 */
final class AssignmentSuggestionService
{
    public function __construct(
        private readonly AssignmentSuggestionEngine $engine,
        private readonly StudentAccessAuthorizer $access,
        private readonly AssignmentSuggestionPreferencesService $preferences,
    ) {}

    /**
     * @return array{enabled: bool, suggestions: list<array<string, mixed>>}
     */
    public function listForTeacher(User $teacher, User $student): array
    {
        $this->assertTeacher($teacher, $student);
        if (! AssignmentSuggestionSettings::enabledForPair($teacher, $student, $this->preferences)) {
            return [
                'enabled' => false,
                'suggestions' => [],
                'preferences' => $this->preferences->bundle($teacher, $student),
            ];
        }

        try {
            $this->syncLatest($teacher, $student);
        } catch (\Throwable $error) {
            report($error);
        }

        $rows = AssignmentSuggestion::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', AssignmentSuggestionStatus::Suggested->value)
            ->latest('id')
            ->limit(8)
            ->get();

        return [
            'enabled' => true,
            'suggestions' => $rows->map(fn (AssignmentSuggestion $row) => $this->present($row))->all(),
            'preferences' => $this->preferences->bundle($teacher, $student),
        ];
    }

    public function recordAfterApproval(User $teacher, TeacherAssignmentRecipient $recipient): ?AssignmentSuggestion
    {

        $recipient->loadMissing(['assignment', 'student']);
        $assignment = $recipient->assignment;
        $student = $recipient->student;
        if (! $assignment instanceof TeacherAssignment || ! $student instanceof User) {
            return null;
        }
        if ((int) $assignment->teacher_id !== (int) $teacher->id) {
            return null;
        }
        $this->assertTeacher($teacher, $student);
        if (! AssignmentSuggestionSettings::enabledForPair($teacher, $student, $this->preferences)) {
            return null;
        }
        if (! $this->isApproved($recipient)) {
            return null;
        }

        $sourceKey = 'recipient:'.(int) $recipient->id;
        $existing = AssignmentSuggestion::query()->where('source_key', $sourceKey)->first();
        if ($existing instanceof AssignmentSuggestion) {
            return $existing;
        }

        $proposal = $this->engine->suggest($this->signals($teacher, $student, $recipient, $assignment));
        if ($proposal === null || $this->rejectedRange($proposal)) {
            return null;
        }
        if ($this->passageAlreadyOpen($teacher, $student, $proposal)) {
            return null;
        }
        if ($this->passageAlreadySuggested($teacher, $student, $proposal)) {
            return AssignmentSuggestion::query()
                ->where('teacher_id', $teacher->id)
                ->where('student_id', $student->id)
                ->where('status', AssignmentSuggestionStatus::Suggested->value)
                ->where('surah_number', (int) $proposal['surah_number'])
                ->where('ayah_start', (int) $proposal['ayah_start'])
                ->where('ayah_end', (int) $proposal['ayah_end'])
                ->where('activity', (string) $proposal['activity'])
                ->first();
        }

        try {
            $row = new AssignmentSuggestion;
            $row->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'organisation_id' => $assignment->organisation_id,
                'teacher_assignment_recipient_id' => $recipient->id,
                'status' => AssignmentSuggestionStatus::Suggested->value,
                'intent' => (string) $proposal['intent'],
                'kind' => (string) $proposal['kind'],
                'activity' => (string) $proposal['activity'],
                'hifz_category' => (string) $proposal['hifz_category'],
                'surah_number' => (int) $proposal['surah_number'],
                'ayah_start' => (int) $proposal['ayah_start'],
                'ayah_end' => (int) $proposal['ayah_end'],
                'repetition_target' => (int) $proposal['repetition_target'],
                'suggested_due_on' => $proposal['suggested_due_on'] ?? null,
                'reason' => (string) $proposal['reason'],
                'evidence' => is_array($proposal['evidence'] ?? null) ? $proposal['evidence'] : [],
                'source_key' => $sourceKey,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return AssignmentSuggestion::query()->where('source_key', $sourceKey)->first();
        }

        return $row->fresh() ?? $row;
    }

    public function dismiss(User $teacher, AssignmentSuggestion $row): AssignmentSuggestion
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless((int) $row->teacher_id === (int) $teacher->id, 404);
        $student = User::query()->findOrFail($row->student_id);
        $this->assertTeacher($teacher, $student);

        $status = $row->status instanceof AssignmentSuggestionStatus ? $row->status->value : (string) $row->status;
        if ($status !== AssignmentSuggestionStatus::Dismissed->value) {
            $row->forceFill([
                'status' => AssignmentSuggestionStatus::Dismissed->value,
                'dismissed_at' => now(),
            ])->save();
        }

        return $row->fresh() ?? $row;
    }

    /**
     * @return array<string, mixed>
     */
    public function present(AssignmentSuggestion $row): array
    {
        $surah = (int) $row->surah_number;
        $intent = $row->intent instanceof AssignmentSuggestionIntent ? $row->intent->value : (string) $row->intent;
        $status = $row->status instanceof AssignmentSuggestionStatus ? $row->status->value : (string) $row->status;

        return [
            'id' => (int) $row->id,
            'student_id' => (int) $row->student_id,
            'status' => $status,
            'intent' => $intent,
            'kind' => (string) $row->kind,
            'activity' => (string) $row->activity,
            'hifz_category' => (string) $row->hifz_category,
            'surah_number' => $surah,
            'surah_name' => QuranMetadata::name($surah),
            'ayah_start' => (int) $row->ayah_start,
            'ayah_end' => (int) $row->ayah_end,
            'label' => QuranMetadata::passageLabel($surah, (int) $row->ayah_start, (int) $row->ayah_end),
            'repetition_target' => (int) $row->repetition_target,
            'suggested_due_on' => $row->suggested_due_on?->toDateString(),
            'reason' => (string) $row->reason,
            'evidence' => is_array($row->evidence) ? $row->evidence : [],
            'source_recipient_id' => $row->teacher_assignment_recipient_id ? (int) $row->teacher_assignment_recipient_id : null,
            'assigns_homework' => false,
            'creates_assignment' => false,
        ];
    }

    private function syncLatest(User $teacher, User $student): void
    {
        $recipient = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->latest('completed_at')
            ->latest('id')
            ->first();
        if ($recipient instanceof TeacherAssignmentRecipient) {
            $this->recordAfterApproval($teacher, $recipient);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function signals(User $teacher, User $student, TeacherAssignmentRecipient $recipient, TeacherAssignment $assignment): array
    {
        $surah = (int) $assignment->surah_number;
        $start = (int) $assignment->ayah_start;
        $end = (int) $assignment->ayah_end;
        $attempts = AiReciteAttempt::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->validScored()
            ->get(['id', 'accuracy_percent']);
        $wordMatch = $attempts->isEmpty()
            ? null
            : (int) round((float) $attempts->avg('accuracy_percent'));

        $assessmentRow = $attempts->isEmpty()
            ? null
            : TeacherRecitationAssessment::query()
                ->where('teacher_id', $teacher->id)
                ->whereIn('ai_recite_attempt_id', $attempts->pluck('id')->all())
                ->latest('id')
                ->first();

        $reflection = StudentSelfAssessment::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->latest('id')
            ->first();

        return [
            'approved' => true,
            'today' => now()->toDateString(),
            'completed_on' => $recipient->completed_at?->toDateString(),
            'assessment' => $this->assessmentSignals($assessmentRow),
            'assignment' => [
                'surah_number' => $surah,
                'ayah_start' => $start,
                'ayah_end' => $end,
                'hifz_category' => (string) ($assignment->hifz_category ?: 'sabaq'),
                'activity' => $assignment->activity,
                'kind' => $assignment->kind instanceof AssignmentKind ? $assignment->kind->value : (string) $assignment->kind,
                'repetition_target' => $assignment->repetition_target ? (int) $assignment->repetition_target : null,
            ],
            'word_match_percent' => $wordMatch,
            'confidence' => $this->confidence($reflection),
            'wants_revision' => $reflection?->wants_revision,
            'weak_ayahs' => $this->weakAyahs($student, $surah, $start, $end, $reflection),
            'pace' => $this->pace($teacher, $student),
            'plan' => $this->planSignals($teacher, $student, $assignment, $surah, $start, $end),
            'schedule' => ['next_lesson_on' => $this->nextLessonOn($teacher, $student)],
            'prior_full_surah_revision' => $this->priorFullSurahRevision($teacher, $student, $surah, $assignment),
            'suggestion_preferences' => $this->preferences->resolvedForGeneration($teacher, $student),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assessmentSignals(?TeacherRecitationAssessment $row): array
    {
        $observations = is_array($row?->observations) ? $row->observations : [];
        $ratings = [];
        foreach (TeacherRecitationAssessment::AREAS as $area) {
            $entry = is_array($observations[$area] ?? null) ? $observations[$area] : [];
            $rating = $entry['rating'] ?? null;
            $ratings[$area] = is_string($rating) && in_array($rating, TeacherRecitationAssessment::RATINGS, true)
                ? $rating
                : null;
        }
        $stars = $row?->tajweed_score !== null ? (int) $row->tajweed_score : null;
        if ($stars !== null && ($stars < 1 || $stars > 5)) {
            $stars = null;
        }
        $complete = $row !== null && ($ratings['memorisation'] !== null || $stars !== null);

        return [
            'complete' => $complete,
            'memorisation' => $ratings['memorisation'],
            'tajweed' => $ratings['tajweed'],
            'pronunciation' => $ratings['pronunciation'],
            'fluency' => $ratings['fluency'],
            'stars' => $stars,
        ];
    }

    private function confidence(?StudentSelfAssessment $reflection): ?string
    {
        $confidence = (string) ($reflection?->confidence ?? '');

        return in_array($confidence, ['low', 'steady', 'confident'], true) ? $confidence : null;
    }

    /**
     * @return list<array{ayah: int, teacher_confirmed: bool}>
     */
    private function weakAyahs(User $student, int $surah, int $start, int $end, ?StudentSelfAssessment $reflection): array
    {
        $found = [];
        MemorisationWeakSpot::query()
            ->where('user_id', $student->id)
            ->where('surah_number', $surah)
            ->whereBetween('ayah_number', [$start, $end])
            ->whereNotIn('status', [MemorisationWeakSpot::STATUS_RESOLVED, MemorisationWeakSpot::STATUS_DORMANT])
            ->where(function ($query) {
                $query->where('teacher_review_status', '!=', MemorisationWeakSpot::REVIEW_DISMISSED)
                    ->orWhereNull('teacher_review_status');
            })
            ->get(['ayah_number', 'teacher_review_status', 'affected_attempt_count'])
            ->each(function (MemorisationWeakSpot $spot) use (&$found) {
                $confirmed = $spot->teacher_review_status === MemorisationWeakSpot::REVIEW_CONFIRMED;
                if (! $confirmed && (int) $spot->affected_attempt_count < SmartRevisionSettings::minWeakSpotAttempts()) {
                    return;
                }
                $ayah = (int) $spot->ayah_number;
                $found[$ayah] = ['ayah' => $ayah, 'teacher_confirmed' => $confirmed || ($found[$ayah]['teacher_confirmed'] ?? false)];
            });

        $text = (string) ($reflection?->difficult_ayahs ?? '');
        if ($text !== '' && preg_match_all('/\d+/', $text, $matches)) {
            foreach ($matches[0] as $raw) {
                $ayah = (int) $raw;
                if ($ayah < $start || $ayah > $end || isset($found[$ayah])) {
                    continue;
                }
                $found[$ayah] = ['ayah' => $ayah, 'teacher_confirmed' => false];
            }
        }

        $rows = array_values($found);
        usort($rows, fn (array $left, array $right) => $left['ayah'] <=> $right['ayah']);

        return $rows;
    }

    /**
     * @return array{typical_span: int|null, on_time_rate: float|null}
     */
    private function pace(User $teacher, User $student): array
    {
        $recent = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereNotNull('completed_at')
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,ayah_start,ayah_end,activity,hifz_category,due_at')
            ->latest('completed_at')
            ->limit(8)
            ->get();

        $spans = [];
        $dueChecks = 0;
        $onTime = 0;
        foreach ($recent as $recipient) {
            $assignment = $recipient->assignment;
            if (! $assignment instanceof TeacherAssignment) {
                continue;
            }
            $newLesson = $assignment->activity === 'hifz' || $assignment->hifz_category === 'sabaq';
            if ($newLesson) {
                $spans[] = max(1, (int) $assignment->ayah_end - (int) $assignment->ayah_start + 1);
            }
            if ($assignment->due_at !== null && $recipient->completed_at !== null) {
                $dueChecks++;
                if ($recipient->completed_at->toDateString() <= $assignment->due_at->toDateString()) {
                    $onTime++;
                }
            }
        }

        return [
            'typical_span' => count($spans) >= 2 ? $this->median($spans) : null,
            'on_time_rate' => $dueChecks > 0 ? round($onTime / $dueChecks, 2) : null,
        ];
    }

    /**
     * @param  list<int>  $values
     */
    private function median(array $values): int
    {
        sort($values);
        $middle = intdiv(count($values), 2);
        if (count($values) % 2 === 1) {
            return $values[$middle];
        }

        return (int) round(($values[$middle - 1] + $values[$middle]) / 2);
    }

    /**
     * @return array{cadence: string|null, next_item: array<string, mixed>|null}
     */
    private function planSignals(User $teacher, User $student, TeacherAssignment $assignment, int $surah, int $start, int $end): array
    {
        $plan = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', LearningPlanStatus::Active->value)
            ->latest('id')
            ->first();
        if (! $plan instanceof LearningPlan) {
            return ['cadence' => null, 'next_item' => null];
        }

        $items = $plan->items()
            ->where('item_status', LearningPlanItemStatus::Planned->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
        $currentOrder = null;
        if ($assignment->learning_plan_item_id) {
            $currentOrder = LearningPlanItem::query()
                ->whereKey($assignment->learning_plan_item_id)
                ->value('sort_order');
        }

        $next = null;
        foreach ($items as $item) {
            if ($currentOrder !== null && (int) $item->sort_order <= (int) $currentOrder) {
                continue;
            }
            if ((int) $item->surah_number === $surah
                && (int) $item->ayah_start === $start
                && (int) $item->ayah_end === $end) {
                continue;
            }
            $count = QuranMetadata::ayahCount((int) $item->surah_number);
            if ($count === null
                || (int) $item->ayah_start < 1
                || (int) $item->ayah_end < (int) $item->ayah_start
                || (int) $item->ayah_end > $count) {
                continue;
            }
            $next = [
                'surah_number' => (int) $item->surah_number,
                'ayah_start' => (int) $item->ayah_start,
                'ayah_end' => (int) $item->ayah_end,
                'hifz_category' => (string) $item->hifz_category,
                'activity' => $item->activity,
                'kind' => (string) $item->kind,
                'repetition_target' => $item->repetition_target ? (int) $item->repetition_target : null,
                'due_on' => $item->due_on?->toDateString(),
            ];
            break;
        }

        $cadence = in_array($plan->cadence, ['weekly', 'monthly'], true) ? (string) $plan->cadence : null;

        return ['cadence' => $cadence, 'next_item' => $next];
    }

    private function nextLessonOn(User $teacher, User $student): ?string
    {
        $groupIds = GroupMembership::query()
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->pluck('learning_group_id');
        if ($groupIds->isEmpty()) {
            return null;
        }

        $lesson = TeacherLesson::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('learning_group_id', $groupIds)
            ->whereDate('lesson_date', '>=', now()->toDateString())
            ->orderBy('lesson_date')
            ->first();

        return $lesson?->lesson_date?->toDateString();
    }

    private function priorFullSurahRevision(User $teacher, User $student, int $surah, TeacherAssignment $current): bool
    {
        $count = QuranMetadata::ayahCount($surah);
        if ($count === null) {
            return false;
        }

        return TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('surah_number', $surah)
            ->where('ayah_start', 1)
            ->where('ayah_end', $count)
            ->where('id', '!=', $current->id)
            ->where(function ($query) {
                $query->where('activity', 'revision')
                    ->orWhereIn('hifz_category', ['sabqi', 'manzil']);
            })
            ->whereHas('recipients', function ($query) use ($student) {
                $query->where('student_id', $student->id)
                    ->where('status', AssignmentStatus::Completed->value);
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function rejectedRange(array $proposal): bool
    {
        $surah = (int) ($proposal['surah_number'] ?? 0);
        $start = (int) ($proposal['ayah_start'] ?? 0);
        $end = (int) ($proposal['ayah_end'] ?? 0);
        $count = QuranMetadata::ayahCount($surah);
        if ($count === null || $start < 1 || $end < $start || $end > $count) {
            return true;
        }

        return ! in_array((string) ($proposal['intent'] ?? ''), AssignmentSuggestionIntent::values(), true);
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function passageAlreadyOpen(User $teacher, User $student, array $proposal): bool
    {
        return TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereNotIn('status', [AssignmentStatus::Completed->value, AssignmentStatus::Cancelled->value])
            ->whereHas('assignment', function ($query) use ($teacher, $proposal) {
                $query->where('teacher_id', $teacher->id)
                    ->where('surah_number', (int) $proposal['surah_number'])
                    ->where('ayah_start', (int) $proposal['ayah_start'])
                    ->where('ayah_end', (int) $proposal['ayah_end'])
                    ->where('activity', (string) $proposal['activity']);
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $proposal
     */
    private function passageAlreadySuggested(User $teacher, User $student, array $proposal): bool
    {
        return AssignmentSuggestion::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', AssignmentSuggestionStatus::Suggested->value)
            ->where('surah_number', (int) $proposal['surah_number'])
            ->where('ayah_start', (int) $proposal['ayah_start'])
            ->where('ayah_end', (int) $proposal['ayah_end'])
            ->where('activity', (string) $proposal['activity'])
            ->exists();
    }

    private function isApproved(TeacherAssignmentRecipient $recipient): bool
    {
        $status = $recipient->status instanceof AssignmentStatus
            ? $recipient->status
            : AssignmentStatus::tryFrom((string) $recipient->status);

        return $status === AssignmentStatus::Completed && $recipient->completed_at !== null;
    }

    private function assertTeacher(User $teacher, User $student): void
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless($teacher->isTeacher() && $this->access->allows($teacher, $student), 404);
    }
}
