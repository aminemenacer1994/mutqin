<?php

namespace App\Services\Performance;

/**
 * Authoritative metric definitions for the student performance engine.
 * No universal student score is defined here.
 */
final class StudentPerformanceMetricCatalog
{
    public const ENGINE_VERSION = 1;

    public const MIN_SCORED_WORDING_CHECKS = 1;

    public const MIN_TEACHER_TAJWEED_CHECKS = 1;

    public const MIN_ASSIGNMENTS_FOR_COMPLETION_RATE = 1;

    /** Teacher weak-spot rollups reuse StudentHifzProgressService::WEAK_SPOT_MIN_EVIDENCE. */
    public const MIN_RECURRING_MISTAKE_OCCURRENCES = 2;

    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'sabaq',
                'label' => 'Sabaq (new memorisation)',
                'denominator' => 'tasks_in_period',
                'formula' => 'completed_sabaq_tasks / assigned_sabaq_tasks in window (created_at or due_at overlap)',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'sabqi',
                'label' => 'Sabqi (recent revision)',
                'denominator' => 'tasks_in_period',
                'formula' => 'completed_sabqi_tasks / assigned_sabqi_tasks',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'manzil',
                'label' => 'Manzil (long-term revision)',
                'denominator' => 'tasks_in_period',
                'formula' => 'completed_manzil_tasks / assigned_manzil_tasks',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'nazra',
                'label' => 'Nazra performance',
                'denominator' => 'tasks_in_period',
                'formula' => 'completed_nazra_tasks / assigned_nazra_tasks',
                'provenance' => ['teacher_verified', 'automated'],
            ],
            [
                'key' => 'tajweed',
                'label' => 'Teacher-assessed Tajweed',
                'denominator' => 'teacher_tajweed_scores',
                'formula' => 'average(tajweed_score) where teacher_recitation_assessments.tajweed_score is set',
                'provenance' => ['teacher_verified'],
                'notes' => 'Acoustic or AI Tajweed detection is not used.',
            ],
            [
                'key' => 'makharij',
                'label' => 'Teacher-assessed Makharij',
                'denominator' => 'published_teacher_marks',
                'formula' => 'count of published, non-draft mushaf annotations with category makharij',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'homework_completion',
                'label' => 'Homework completion',
                'denominator' => 'tasks_due',
                'formula' => 'completed_due_tasks / tasks_with_due_at in window',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'revision_consistency',
                'label' => 'Revision consistency',
                'denominator' => 'revision_tasks_due',
                'formula' => 'revision_done / revision_due from HomeworkLessonMonitor',
                'provenance' => ['automated', 'teacher_verified'],
            ],
            [
                'key' => 'attendance',
                'label' => 'Attendance',
                'denominator' => 'marked_lessons',
                'formula' => '(present + late) / (present + absent + late + excused)',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'ai_word_match',
                'label' => 'AI Recite wording match',
                'denominator' => 'valid_scored_unique_checks',
                'formula' => 'average(accuracy_percent) after validScored scope and ScoredAttemptIdentity dedupe',
                'provenance' => ['automated'],
                'notes' => 'Distinct from Tajweed. Excludes incomplete, invalid band, and duplicate retries.',
            ],
            [
                'key' => 'memorisation_retention',
                'label' => 'Memorisation retention',
                'denominator' => 'memorised_ayahs',
                'formula' => 'reviewed_ayahs_in_period / memorised_ayahs',
                'provenance' => ['automated', 'teacher_verified'],
            ],
            [
                'key' => 'recurring_mistake_reduction',
                'label' => 'Recurring mistake reduction',
                'denominator' => 'teacher_marks',
                'formula' => 'recurring teacher word-coaching marks with count >= 2 in period',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'quran_coverage',
                'label' => 'Teacher-verified Qur\'an coverage',
                'denominator' => 'memorisation_progress',
                'formula' => 'ayah counts from memorisation_progress (not wording accuracy)',
                'provenance' => ['teacher_verified', 'automated'],
            ],
            [
                'key' => 'progressive_mushaf_hiding',
                'label' => 'Progressive Mushaf Hiding assistance',
                'denominator' => 'assignments_with_hiding',
                'formula' => 'starting_visibility_percent distribution on assignments with progressive_hiding enabled',
                'provenance' => ['teacher_verified'],
            ],
            [
                'key' => 'hifz_examination',
                'label' => 'Hifz examination results',
                'denominator' => 'submitted_attempts',
                'formula' => 'completed_question_count / question_count for submitted attempts in period',
                'provenance' => ['teacher_verified', 'automated'],
            ],
        ];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function provenanceLegend(): array
    {
        return [
            ['key' => 'teacher_verified', 'label' => 'Marked or approved by the teacher'],
            ['key' => 'self_reported', 'label' => 'Learner-entered practice (not used for graded averages)'],
            ['key' => 'automated', 'label' => 'Generated from platform records (wording match, counts)'],
            ['key' => 'unassessed', 'label' => 'No verified data in this category for the period'],
        ];
    }
}