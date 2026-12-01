<?php

namespace Tests\Unit;

use App\Services\Reports\WeeklyStudentReportPdfPresenter;
use PHPUnit\Framework\TestCase;

class WeeklyStudentReportPdfPresenterTest extends TestCase
{
    public function test_parent_shape_maps_sections_for_pdf(): void
    {
        $presenter = new WeeklyStudentReportPdfPresenter;
        $view = $presenter->fromParentLearningReport([
            'name' => 'Adam',
            'period_label' => '16 Nov – 22 Nov 2026',
            'period_start' => '2026-11-16',
            'period_end' => '2026-11-22',
            'cadence' => 'week',
            'generated_at' => '2026-11-23T08:00:00+00:00',
            'assignments' => ['assigned' => 2, 'completed' => 1],
            'wording' => ['direction' => 'up', 'is_tajweed' => false, 'plain' => 'Practice checks improved.'],
        ]);

        $this->assertSame('parent', $view['variant']);
        $this->assertSame('Adam', $view['student_name']);
        $this->assertSame('week', $view['cadence']);
        $this->assertSame('Practice checks improved.', $view['wording']['plain']);
    }

    public function test_teacher_shape_pulls_attendance_from_summary(): void
    {
        $presenter = new WeeklyStudentReportPdfPresenter;
        $view = $presenter->fromTeacherProgressReport([
            'period_label' => '16 Nov – 22 Nov 2026',
            'period_start' => '2026-11-16',
            'period_end' => '2026-11-22',
            'period_type' => 'week',
            'generated_at' => '2026-11-23T08:00:00+00:00',
            'approved_at' => '2026-11-23T09:00:00+00:00',
            'teacher_notes' => 'Well done.',
            'payload' => [
                'student' => ['name' => 'Sara'],
                'summary' => [
                    'attendance' => ['plain' => 'Present 4 of 5 days.', 'rate_percent' => 80],
                    'ai_word_match_average' => 88,
                ],
                'performance_engine' => [
                    'hifz_examinations' => [
                        ['attempt_id' => 9, 'completion_percent' => 100, 'submitted_at' => '2026-11-20T10:00:00Z'],
                    ],
                ],
            ],
        ]);

        $this->assertSame('teacher', $view['variant']);
        $this->assertSame('Present 4 of 5 days.', $view['attendance']['plain']);
        $this->assertSame(88, $view['ai_word_match_average']);
        $this->assertStringStartsWith('Approved', $view['generated_label']);
        $this->assertCount(1, $view['performance_engine']['hifz_examinations']);
    }
}