<?php

namespace Tests\Unit;

use App\Services\Teacher\AssignmentSuggestions\RuleBasedAssignmentSuggestionEngine;
use App\Support\QuranMetadata;
use Tests\TestCase;

class RuleBasedAssignmentSuggestionEngineTest extends TestCase
{
    private RuleBasedAssignmentSuggestionEngine $engine;

    protected function setUp(): void
    {
        parent::setUp();
        $this->engine = new RuleBasedAssignmentSuggestionEngine;
    }

    public function test_incomplete_or_unapproved_homework_is_withheld(): void
    {
        $this->assertNull($this->engine->suggest($this->signals(['approved' => false])));
        $this->assertNull($this->engine->suggest($this->signals([
            'assessment' => ['complete' => false, 'memorisation' => null, 'stars' => null],
        ])));
        $this->assertNull($this->engine->suggest($this->signals([
            'assessment' => [
                'complete' => true,
                'memorisation' => null,
                'tajweed' => null,
                'pronunciation' => null,
                'fluency' => null,
                'stars' => null,
            ],
        ])));
    }

    public function test_progression_stays_inside_the_surah_and_never_invents_an_ayah(): void
    {
        $suggestion = $this->engine->suggest($this->signals());

        $this->assertNotNull($suggestion);
        $this->assertSame('progression', $suggestion['intent']);
        $this->assertSame(1, $suggestion['surah_number']);
        $this->assertSame(4, $suggestion['ayah_start']);
        $this->assertSame(6, $suggestion['ayah_end']);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(1), $suggestion['ayah_end']);
        $this->assertFalse($suggestion['evidence']['creates_assignment']);
    }

    public function test_end_of_fatiha_continues_to_an_nas_not_the_next_number(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assignment' => ['ayah_start' => 5, 'ayah_end' => 7],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame(114, $suggestion['surah_number']);
        $this->assertSame(1, $suggestion['ayah_start']);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(114), $suggestion['ayah_end']);
        $this->assertNotSame(2, $suggestion['surah_number']);
        $this->assertSame('quran_path', $suggestion['evidence']['next_surah_source']);
    }

    public function test_juz_amma_and_the_end_of_the_path_do_not_follow_numerical_order(): void
    {
        $afterNas = $this->engine->suggest($this->signals([
            'assignment' => ['surah_number' => 114, 'ayah_start' => 4, 'ayah_end' => 6],
        ]));
        $this->assertNotNull($afterNas);
        $this->assertSame(113, $afterNas['surah_number']);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(113), $afterNas['ayah_end']);

        $afterNaba = $this->engine->suggest($this->signals([
            'assignment' => [
                'surah_number' => 78,
                'ayah_start' => 1,
                'ayah_end' => QuranMetadata::ayahCount(78),
                'activity' => 'revision',
                'hifz_category' => 'manzil',
            ],
            'pace' => ['typical_span' => 5, 'on_time_rate' => 1],
        ]));
        $this->assertNotNull($afterNaba);
        $this->assertSame(2, $afterNaba['surah_number']);
        $this->assertSame(1, $afterNaba['ayah_start']);
        $this->assertLessThanOrEqual(10, $afterNaba['ayah_end']);
        $this->assertNotSame(79, $afterNaba['surah_number']);

        $afterMursalat = $this->engine->suggest($this->signals([
            'assignment' => [
                'surah_number' => 77,
                'ayah_start' => 1,
                'ayah_end' => QuranMetadata::ayahCount(77),
                'activity' => 'revision',
                'hifz_category' => 'manzil',
            ],
        ]));
        $this->assertNull($afterMursalat);
    }

    public function test_a_successful_new_surah_is_revised_in_full_before_moving_on(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assignment' => ['ayah_start' => 1, 'ayah_end' => 7],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('full_surah_revision', $suggestion['intent']);
        $this->assertSame(1, $suggestion['surah_number']);
        $this->assertSame(1, $suggestion['ayah_start']);
        $this->assertSame(7, $suggestion['ayah_end']);
        $this->assertSame('revision', $suggestion['activity']);
        $this->assertSame('manzil', $suggestion['hifz_category']);
    }

    public function test_teacher_assessment_outranks_a_high_wording_match(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assessment' => ['memorisation' => 'needs_work', 'stars' => 5],
            'word_match_percent' => 99,
            'weak_ayahs' => [
                ['ayah' => 2, 'teacher_confirmed' => true],
                ['ayah' => 8, 'teacher_confirmed' => true],
            ],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('targeted_revision', $suggestion['intent']);
        $this->assertSame(1, $suggestion['surah_number']);
        $this->assertSame(2, $suggestion['ayah_start']);
        $this->assertSame(2, $suggestion['ayah_end']);
        $this->assertTrue($suggestion['evidence']['teacher_priority']);
        $this->assertNotSame('progression', $suggestion['intent']);
    }

    public function test_conflicting_automated_signals_do_not_advance_the_student(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'word_match_percent' => 40,
            'confidence' => 'low',
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('consolidation', $suggestion['intent']);
        $this->assertSame(1, $suggestion['surah_number']);
        $this->assertSame(1, $suggestion['ayah_start']);
        $this->assertSame(3, $suggestion['ayah_end']);
        $this->assertSame(4, $suggestion['repetition_target']);
    }

    public function test_a_low_star_rating_blocks_progression_even_when_memorisation_is_sound(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assessment' => ['memorisation' => 'sound', 'stars' => 2],
            'word_match_percent' => 96,
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('consolidation', $suggestion['intent']);
        $this->assertSame(1, $suggestion['ayah_start']);
        $this->assertSame(3, $suggestion['ayah_end']);
    }

    public function test_tajweed_needs_work_repeats_the_same_passage_as_tajweed(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assessment' => ['memorisation' => 'strong', 'tajweed' => 'needs_work', 'stars' => 2],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('consolidation', $suggestion['intent']);
        $this->assertSame('tajweed', $suggestion['activity']);
        $this->assertSame(1, $suggestion['ayah_start']);
        $this->assertSame(3, $suggestion['ayah_end']);
    }

    public function test_learning_plan_chooses_the_next_surah_and_an_invalid_plan_is_ignored(): void
    {
        $planned = $this->engine->suggest($this->signals([
            'assignment' => ['surah_number' => 2, 'ayah_start' => 1, 'ayah_end' => 5],
            'plan' => ['next_item' => [
                'surah_number' => 36,
                'ayah_start' => 1,
                'ayah_end' => 3,
                'activity' => 'hifz',
                'hifz_category' => 'sabaq',
                'kind' => 'ai_recite',
                'repetition_target' => 4,
                'due_on' => '2026-12-10',
            ]],
        ]));

        $this->assertNotNull($planned);
        $this->assertSame(36, $planned['surah_number']);
        $this->assertSame(1, $planned['ayah_start']);
        $this->assertSame(3, $planned['ayah_end']);
        $this->assertSame(4, $planned['repetition_target']);
        $this->assertSame('2026-12-10', $planned['suggested_due_on']);
        $this->assertSame('learning_plan', $planned['evidence']['next_surah_source']);
        $this->assertNotSame(3, $planned['surah_number']);

        $ignored = $this->engine->suggest($this->signals([
            'plan' => ['next_item' => [
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 99,
                'activity' => 'hifz',
                'hifz_category' => 'sabaq',
                'kind' => 'practice',
            ]],
        ]));
        $this->assertNotNull($ignored);
        $this->assertSame(1, $ignored['surah_number']);
        $this->assertSame(4, $ignored['ayah_start']);
        $this->assertSame(6, $ignored['ayah_end']);
    }

    public function test_pace_shrinks_the_next_portion_and_a_missing_schedule_has_no_deadline(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'assignment' => ['surah_number' => 2, 'ayah_start' => 1, 'ayah_end' => 10],
            'pace' => ['typical_span' => 4, 'on_time_rate' => 0.25],
            'plan' => ['cadence' => null],
            'schedule' => ['next_lesson_on' => null],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame(2, $suggestion['surah_number']);
        $this->assertSame(11, $suggestion['ayah_start']);
        $this->assertSame(12, $suggestion['ayah_end']);
        $this->assertNull($suggestion['suggested_due_on']);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(2), $suggestion['ayah_end']);
    }

    public function test_the_next_lesson_sets_the_deadline_ahead_of_a_weekly_cadence(): void
    {
        $suggestion = $this->engine->suggest($this->signals([
            'plan' => ['cadence' => 'weekly'],
            'schedule' => ['next_lesson_on' => '2026-12-03'],
        ]));

        $this->assertNotNull($suggestion);
        $this->assertSame('2026-12-03', $suggestion['suggested_due_on']);

        $weekly = $this->engine->suggest($this->signals([
            'plan' => ['cadence' => 'weekly'],
        ]));
        $this->assertSame('2026-12-08', $weekly['suggested_due_on']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function signals(array $overrides = []): array
    {
        $base = [
            'approved' => true,
            'today' => '2026-12-01',
            'completed_on' => '2026-12-01',
            'assessment' => [
                'complete' => true,
                'memorisation' => 'strong',
                'tajweed' => 'strong',
                'pronunciation' => 'sound',
                'fluency' => 'sound',
                'stars' => 5,
            ],
            'assignment' => [
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 3,
                'hifz_category' => 'sabaq',
                'activity' => 'hifz',
                'kind' => 'practice',
                'repetition_target' => 3,
            ],
            'word_match_percent' => 92,
            'confidence' => 'steady',
            'wants_revision' => false,
            'weak_ayahs' => [],
            'pace' => ['typical_span' => null, 'on_time_rate' => null],
            'plan' => ['cadence' => null, 'next_item' => null],
            'schedule' => ['next_lesson_on' => null],
            'prior_full_surah_revision' => false,
        ];

        return array_replace_recursive($base, $overrides);
    }
}
